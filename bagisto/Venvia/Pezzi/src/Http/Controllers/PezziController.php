<?php

namespace Venvia\Pezzi\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;
use Venvia\Pezzi\DataGrids\PezziDataGrid;
use Venvia\Pezzi\Models\Pezzo;
use Venvia\Pezzi\Services\Magazzino;
use Venvia\Pezzi\Services\Ponte;
use Venvia\Pezzi\Services\Registro;

class PezziController extends Controller
{
    public function __construct(private Magazzino $magazzino, private Ponte $ponte) {}

    public function index()
    {
        if (request()->ajax()) {
            return datagrid(PezziDataGrid::class)->process();
        }

        return view('venvia::index', [
            'reale' => $this->ponte->reale(),
            'configurato' => $this->ponte->configurato(),
            'contatto' => Ponte::stato('ultimo_contatto'),
            'errore' => Ponte::stato('ultimo_errore'),
            'conflitti' => Pezzo::whereNotNull('conflitto_uid')->count(),
        ]);
    }

    public function create()
    {
        return view('venvia::form', ['pezzo' => new Pezzo(['condizione' => 'used', 'stato' => 'disponibile', 'canale' => 'entrambi', 'regime_iva' => 'margine', 'tipo_seriale' => 'nessuno']), 'prodotto' => null]);
    }

    public function edit(int $id)
    {
        $pezzo = Pezzo::findOrFail($id);

        return view('venvia::form', ['pezzo' => $pezzo, 'prodotto' => $pezzo->prodotto]);
    }

    public function store(Request $richiesta)
    {
        return $this->salva($richiesta, new Pezzo);
    }

    public function update(Request $richiesta, int $id)
    {
        return $this->salva($richiesta, Pezzo::findOrFail($id));
    }

    private function salva(Request $richiesta, Pezzo $pezzo)
    {
        if ($pezzo->stato === 'venduto') {
            return $this->torna($pezzo, 'error', 'Il pezzo è già venduto e non si può modificare.');
        }

        foreach (['prezzo', 'costo', 'spese'] as $importo) {
            $richiesta->merge([$importo => str_replace(',', '.', (string) $richiesta->input($importo))]);
        }

        $dati = $richiesta->validate([
            'codice' => ['nullable', 'string', 'max:32', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('venvia_pezzi')->ignore($pezzo->id)],
            'riferimento' => ['nullable', 'string', 'max:64'],
            'nome' => ['required', 'string', 'max:120', 'not_regex:/[<>;=#{}]/'],
            'descrizione' => ['nullable', 'string', 'max:20000'],
            'prezzo' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'condizione' => ['required', Rule::in(array_keys(Pezzo::CONDIZIONI))],
            'grado' => ['nullable', Rule::in(array_keys(Pezzo::GRADI))],
            'tipo_seriale' => ['required', Rule::in(array_keys(Pezzo::SERIALI))],
            'seriale' => [
                'nullable', 'required_unless:tipo_seriale,nessuno', 'string', 'max:64',
                Rule::unique('venvia_pezzi')->ignore($pezzo->id)->whereNot('stato', 'venduto'),
                function ($campo, $valore, $errore) use ($richiesta): void {
                    if ($richiesta->input('tipo_seriale') === 'imei' && ! Pezzo::imeiValido((string) $valore)) {
                        $errore('IMEI non valido: servono 15 cifre, controllare anche l\'ultima.');
                    }
                },
            ],
            'costo' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'spese' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'regime_iva' => ['required', Rule::in(array_keys(Pezzo::REGIMI))],
            'canale' => ['required', Rule::in(array_keys(Pezzo::CANALI))],
            'stato' => ['required', Rule::in(['lavorazione', 'disponibile', 'ritirato'])],
            'note' => ['nullable', 'string', 'max:20000'],
        ], [
            'seriale.required_unless' => 'Indicare il seriale, oppure scegliere "Nessuno".',
            'seriale.unique' => 'Questo seriale è già su un altro pezzo non venduto.',
            'codice.unique' => 'Questo codice è già usato.',
        ]);

        // Se il testo non è cambiato si conserva la formattazione data dalla pagina prodotto.
        $testo = (string) ($dati['descrizione'] ?? '');
        $invariata = $pezzo->exists && $this->pulisci($testo) === $this->pulisci(self::testoSemplice($pezzo->prodotto?->description));

        $pezzo->fill([
            'codice' => $dati['codice'] ?? $pezzo->codice,
            'seriale' => $dati['tipo_seriale'] === 'nessuno' ? null : $dati['seriale'],
        ] + array_intersect_key($dati, array_flip(['condizione', 'grado', 'tipo_seriale', 'regime_iva', 'canale', 'stato', 'note'])));

        $this->applicaCosti($pezzo, $dati);
        $this->controllaRettifica($pezzo);
        $vecchioPrezzo = $pezzo->exists ? (float) $pezzo->prodotto?->price : null;

        try {
            $this->magazzino->salva($pezzo, [
                'riferimento' => $dati['riferimento'] ?? null,
                'nome' => $dati['nome'],
                'descrizione' => $invariata ? null : nl2br(e($testo)),
                'prezzo' => $dati['prezzo'],
            ]);
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        if ($vecchioPrezzo !== null && $vecchioPrezzo !== (float) $dati['prezzo']) {
            app(Registro::class)->nota('prezzo: '.$vecchioPrezzo.' > '.(float) $dati['prezzo']);
        }

        return redirect()->route('admin.venvia.pezzi.index')->with('success', 'Pezzo '.$pezzo->codice.' salvato.');
    }

    /** Chi non vede un importo non può nemmeno cambiarlo: quello esistente resta com'è. */
    private function applicaCosti(Pezzo $pezzo, array $dati): void
    {
        $costi = bouncer()->hasPermission('venvia.pezzi.costi');

        if ($costi || bouncer()->hasPermission('venvia.pezzi.spese')) {
            $pezzo->spese = (float) ($dati['spese'] ?? 0);
        }

        if (! $costi) {
            return;
        }

        $costo = (float) ($dati['costo'] ?? 0);

        if ($costo !== (float) $pezzo->costo && ! bouncer()->hasPermission('venvia.pezzi.oltre_limite')) {
            $limite = Ponte::stato('limite_acquisto');

            if ($costo > (float) $limite) {
                throw ValidationException::withMessages(['costo' => $limite === null
                    ? 'Il limite di acquisto non è ancora impostato: il pezzo va registrato da un responsabile autorizzato.'
                    : 'Oltre il limite di '.core()->formatBasePrice((float) $limite).' per acquisto serve un responsabile autorizzato.']);
            }
        }

        $pezzo->costo = $costo;
    }

    private function controllaRettifica(Pezzo $pezzo): void
    {
        $ritiro = $pezzo->exists && $pezzo->isDirty('stato') && in_array('ritirato', [$pezzo->stato, $pezzo->getOriginal('stato')], true);

        if ($ritiro && ! bouncer()->hasPermission('venvia.pezzi.rettifica')) {
            throw ValidationException::withMessages(['stato' => 'Per ritirare un pezzo o rimetterlo in magazzino serve un responsabile autorizzato.']);
        }
    }

    public static function testoSemplice(?string $html): string
    {
        return html_entity_decode(strip_tags((string) $html), ENT_QUOTES);
    }

    private function pulisci(string $testo): string
    {
        return trim(preg_replace('/\s+/', ' ', $testo));
    }

    public function vendi(int $id)
    {
        $pezzo = Pezzo::findOrFail($id);
        app(Registro::class)->nota('Pezzo '.$pezzo->codice);

        return $this->magazzino->vendiAlBanco($pezzo)
            ? $this->torna($pezzo, 'success', 'Pezzo '.$pezzo->codice.' venduto al banco. Lo scontrino va emesso a parte.')
            : $this->torna($pezzo, 'error', 'Il pezzo non è più disponibile.');
    }

    public function annulla(int $id)
    {
        $pezzo = Pezzo::findOrFail($id);

        return $this->magazzino->annullaVenditaAlBanco($pezzo)
            ? $this->torna($pezzo, 'success', 'Vendita annullata: il pezzo è di nuovo disponibile.')
            : $this->torna($pezzo, 'error', 'Questa vendita non si può annullare da qui.');
    }

    public function sincronizza()
    {
        try {
            $esito = $this->ponte->sincronizza();

            return redirect()->route('admin.venvia.pezzi.index')->with('success', 'Sincronizzato: '.$esito['inviati'].' inviati, '.$esito['ricevuti'].' ricevuti.');
        } catch (Throwable $e) {
            return redirect()->route('admin.venvia.pezzi.index')->with('error', $e->getMessage());
        }
    }

    private function torna(Pezzo $pezzo, string $tipo, string $messaggio)
    {
        return redirect()->route('admin.venvia.pezzi.edit', $pezzo->id)->with($tipo, $messaggio);
    }
}
