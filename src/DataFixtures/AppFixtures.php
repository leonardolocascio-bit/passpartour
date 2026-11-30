<?php

namespace App\DataFixtures;

use App\Entity\Attivita;
use App\Entity\Campagna;
use App\Entity\Cliente;
use App\Entity\Conversazione;
use App\Entity\Messaggio;
use App\Entity\Destinazione;
use App\Entity\Fornitore;
use App\Entity\Lead;
use App\Entity\Offerta;
use App\Entity\Preventivo;
use App\Entity\RegolaNurturing;
use App\Entity\ScenarioPreventivo;
use App\Entity\TappaViaggio;
use App\Entity\Tema;
use App\Entity\Tipologia;
use App\Entity\Utente;
use App\Entity\VoceCosto;
use App\Enum\CanaleMessaggio;
use App\Enum\CategoriaVoce;
use App\Enum\DirezioneMessaggio;
use App\Enum\FonteLead;
use App\Enum\StatoLead;
use App\Enum\StatoPreventivo;
use App\Enum\TemaViaggio;
use App\Enum\TipoAttivita;
use App\Enum\TipologiaViaggio;
use App\Enum\TrattamentoHotel;
use App\Service\MotoreNurturing;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AppFixtures extends Fixture
{
    public function __construct(
        private UserPasswordHasherInterface $hasher,
        private MotoreNurturing $motore,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        // ---- Utenti ----
        $master = $this->utente('master@passpartour.local', 'Sara', 'Conti', ['ROLE_ADMIN']);
        $giulia = $this->utente('giulia@passpartour.local', 'Giulia', 'Rossi', ['ROLE_AGENTE']);
        $marco = $this->utente('marco@passpartour.local', 'Marco', 'Bianchi', ['ROLE_AGENTE']);
        foreach ([$master, $giulia, $marco] as $u) {
            $manager->persist($u);
        }

        // ---- Campagne ----
        $maldive = $this->campagna('Maldive Inverno 2026', FonteLead::META, '3500.00');
        $nyc = $this->campagna('Capodanno a New York', FonteLead::GOOGLE, '2200.00');
        $grecia = $this->campagna('Estate Grecia Isole', FonteLead::META, '1800.00');
        $fiera = $this->campagna('Fiera del Turismo (banco)', FonteLead::MANUALE, null);
        foreach ([$maldive, $nyc, $grecia, $fiera] as $c) {
            $manager->persist($c);
        }

        // ---- Regole di nurturing (automazioni per stato) ----
        $regole = [
            [StatoLead::NUOVO, TipoAttivita::EMAIL, 'Invia email di benvenuto', 0, 0],
            [StatoLead::NUOVO, TipoAttivita::CHIAMATA, 'Prima chiamata di qualifica', 1, 1],
            [StatoLead::CONTATTATO, TipoAttivita::EMAIL, 'Prepara e invia il preventivo', 2, 0],
            [StatoLead::PREVENTIVO_INVIATO, TipoAttivita::CHIAMATA, 'Follow-up sul preventivo', 2, 0],
            [StatoLead::PREVENTIVO_INVIATO, TipoAttivita::WHATSAPP, 'Promemoria WhatsApp preventivo', 5, 1],
            [StatoLead::TRATTATIVA, TipoAttivita::APPUNTAMENTO, 'Incontro/call di chiusura', 1, 0],
        ];
        foreach ($regole as $r) {
            $manager->persist(
                (new RegolaNurturing())
                    ->setStato($r[0])->setTipo($r[1])->setTitolo($r[2])
                    ->setGiorniOffset($r[3])->setOrdinamento($r[4])
            );
        }

        // ---- Lead ----
        $datiLead = [
            ['Luca', 'Ferrari', 'luca.ferrari@example.com', '3391112233', $maldive, FonteLead::META, StatoLead::NUOVO, 'Maldive', 'Feb 2026', 2, '4200.00', $giulia],
            ['Anna', 'Greco', 'anna.greco@example.com', '3480099887', $maldive, FonteLead::META, StatoLead::CONTATTATO, 'Maldive', 'Gen 2026', 2, '5000.00', $giulia],
            ['Davide', 'Riva', 'davide.riva@example.com', '3396655443', $nyc, FonteLead::GOOGLE, StatoLead::PREVENTIVO_INVIATO, 'New York', 'Dic 2026', 2, '3800.00', $marco],
            ['Chiara', 'Marino', 'chiara.marino@example.com', '3475544332', $grecia, FonteLead::META, StatoLead::TRATTATIVA, 'Santorini', 'Lug 2026', 4, '6000.00', $giulia],
            ['Paolo', 'Bruno', 'paolo.bruno@example.com', '3311234567', $grecia, FonteLead::META, StatoLead::NUOVO, 'Mykonos', 'Ago 2026', 2, '3000.00', $marco],
            ['Elena', 'Costa', 'elena.costa@example.com', '3399988776', $nyc, FonteLead::GOOGLE, StatoLead::CONTATTATO, 'New York', 'Dic 2026', 3, '5500.00', $marco],
            ['Simone', 'Galli', 'simone.galli@example.com', '3487766554', $fiera, FonteLead::MANUALE, StatoLead::VINTO, 'Sharm el Sheikh', 'Nov 2026', 2, '2400.00', $giulia],
            ['Martina', 'Fontana', 'martina.fontana@example.com', '3391122334', $maldive, FonteLead::META, StatoLead::PERSO, 'Maldive', 'Mar 2026', 2, '4000.00', $marco],
            ['Roberto', 'Serra', 'roberto.serra@example.com', null, null, FonteLead::WEBHOOK, StatoLead::NUOVO, 'Caraibi', 'Feb 2026', 2, '5200.00', null],
            ['Federica', 'Villa', 'federica.villa@example.com', '3466677889', $grecia, FonteLead::CSV, StatoLead::CONTATTATO, 'Creta', 'Giu 2026', 2, '2800.00', $giulia],
        ];

        /** @var Lead[] $leadByNome */
        $leadByNome = [];
        foreach ($datiLead as $d) {
            $lead = (new Lead())
                ->setNome($d[0])->setCognome($d[1])->setEmail($d[2])->setTelefono($d[3])
                ->setCampagna($d[4])->setFonte($d[5])->setStato($d[6])
                ->setDestinazione($d[7])->setPeriodo($d[8])->setNumeroPasseggeri($d[9])
                ->setBudgetIndicativo($d[10])->setAssegnatario($d[11])->setConsensoMarketing(true);
            $manager->persist($lead);
            $leadByNome[$d[0]] = $lead;
        }

        // Un paio di attività sui lead in lavorazione
        $manager->persist($this->attivita($leadByNome['Anna'], TipoAttivita::CHIAMATA, 'Prima chiamata di qualifica', $giulia, true));
        $manager->persist($this->attivita($leadByNome['Chiara'], TipoAttivita::EMAIL, 'Inviato preventivo Santorini', $giulia, true));
        $manager->persist($this->attivita($leadByNome['Chiara'], TipoAttivita::APPUNTAMENTO, 'Videocall di chiusura', $giulia, false));

        // ---- Cliente convertito (con i dati di fatturazione completi) ----
        $cliente = (new Cliente())
            ->setNome('Simone')->setCognome('Galli')
            ->setEmail('simone.galli@example.com')->setTelefono('3487766554')
            ->setCodiceFiscale('GLLSMN85M10H501W')
            ->setIndirizzo('Via dei Platani 12')->setCap('70121')->setCitta('Bari')->setProvincia('BA');
        $manager->persist($cliente);
        $leadByNome['Simone']->setCliente($cliente);

        // ---- Vendita demo (pratica in lavorazione per il cliente convertito) ----
        $vendita = (new \App\Entity\Vendita())
            ->setTitolo('Crociera Mediterraneo · Agosto 2026')
            ->setLead($leadByNome['Simone'])
            ->setCliente($cliente)
            ->setStato(\App\Enum\StatoVendita::IN_LAVORAZIONE)
            ->setImportoTotale('3200.00')
            ->setCostoFornitore('2780.00')
            ->setMargine('420.00')
            ->setNote('Cabina con balcone confermata; documenti ok.');
        $manager->persist($vendita);
        $manager->persist((new Attivita())
            ->setLead($leadByNome['Simone'])->setTipo(TipoAttivita::OPERATIVA)
            ->setTitolo('Bloccare escursioni a Santorini e Mykonos')
            ->setDataScadenza(new \DateTimeImmutable('+7 days'))->setAssegnatario($giulia));

        // ---- Rubrica fornitori ----
        $fornitori = [];
        foreach ([
            ['Giramondo Tour Operator', 'Tour operator', 'Paolo Neri', 'booking@giramondo.example', '0805551234'],
            ['Alpitour World', 'Tour operator', null, 'agenzie@alpitour.example', null],
            ['SkyFly Airlines', 'Compagnia aerea', 'Ufficio gruppi', 'gruppi@skyfly.example', '0699887766'],
            ['Nova Assicurazioni Viaggio', 'Assicurazioni', 'Laura Bruni', 'polizze@nova.example', '0287654321'],
        ] as [$ragione, $tipo, $referente, $email, $telefono]) {
            $fornitore = (new Fornitore())
                ->setRagioneSociale($ragione)->setTipo($tipo)
                ->setReferente($referente)->setEmail($email)->setTelefono($telefono);
            $manager->persist($fornitore);
            $fornitori[$ragione] = $fornitore;
        }

        // ---- Profilo agenzia (intestazione fatture) ----
        $manager->persist((new \App\Entity\ProfiloAgenzia())
            ->setDenominazione('Passpartour Viaggi srl')
            ->setPartitaIva('08765432109')
            ->setCodiceFiscale('08765432109')
            ->setIndirizzo('Corso Vittorio Emanuele 45')->setCap('70122')->setComune('Bari')->setProvincia('BA')
            ->setIban('IT60X0542811101000000123456')
            ->setRegimeFatturazione('74ter'));

        // ---- Contabilità: conti, categorie, metodi, canoni, prima nota ----
        $banca = (new \App\Entity\Conto())->setNome('Banca Intesa ··4521')
            ->setSaldoIniziale('12000.00', new \DateTimeImmutable('first day of january this year'));
        $cassa = (new \App\Entity\Conto())->setNome('Cassa agenzia');
        $manager->persist($banca);
        $manager->persist($cassa);

        $categorie = [];
        foreach ([
            [\App\Enum\TipoMovimento::INCASSO, 'Incassi pratiche'],
            [\App\Enum\TipoMovimento::INCASSO, 'Commissioni tour operator'],
            [\App\Enum\TipoMovimento::PAGAMENTO, 'Fornitori viaggi'],
            [\App\Enum\TipoMovimento::PAGAMENTO, 'Sede e utenze'],
            [\App\Enum\TipoMovimento::PAGAMENTO, 'Marketing'],
            [\App\Enum\TipoMovimento::PAGAMENTO, 'Software e portali'],
        ] as $i => [$tipo, $nome]) {
            $categoria = (new \App\Entity\CategoriaMovimento($tipo, $nome))->setOrdine($i);
            $manager->persist($categoria);
            $categorie[$nome] = $categoria;
        }

        $metodi = [];
        foreach (['Bonifico', 'POS', 'Contanti', 'Carta'] as $nomeMetodo) {
            $metodo = new \App\Entity\MetodoPagamento($nomeMetodo);
            $manager->persist($metodo);
            $metodi[$nomeMetodo] = $metodo;
        }

        $manager->persist((new \App\Entity\Canone())
            ->setDescrizione('Affitto ufficio')->setImporto('950.00')->setConIva(true)
            ->setDataInizio(new \DateTimeImmutable('first day of january this year'))
            ->setCategoria($categorie['Sede e utenze'])->setConto($banca)->setMetodo($metodi['Bonifico']));
        $manager->persist((new \App\Entity\Canone())
            ->setDescrizione('Gestionale e portali')->setImporto('120.00')->setConIva(true)
            ->setDataInizio(new \DateTimeImmutable('first day of january this year'))
            ->setCategoria($categorie['Software e portali'])->setConto($banca)->setMetodo($metodi['Carta']));

        $movimenti = [];
        foreach ([
            // [giorni fa, tipo, descrizione, imponibile, iva, categoria, conto, metodo, fornitore, vendita]
            [10, \App\Enum\TipoMovimento::INCASSO, 'Acconto 25% · Crociera Mediterraneo', '800.00', '0', 'Incassi pratiche', $banca, 'Bonifico', null, $vendita],
            [18, \App\Enum\TipoMovimento::INCASSO, 'Commissione Giramondo · pratica Sharm', '240.00', '22', 'Commissioni tour operator', $banca, 'Bonifico', 'Giramondo Tour Operator', null],
            [8, \App\Enum\TipoMovimento::PAGAMENTO, 'Acconto fornitore crociera', '1390.00', '0', 'Fornitori viaggi', $banca, 'Bonifico', 'Giramondo Tour Operator', $vendita],
            [25, \App\Enum\TipoMovimento::PAGAMENTO, 'Affitto ufficio · mese scorso', '950.00', '22', 'Sede e utenze', $banca, 'Bonifico', null, null],
            [5, \App\Enum\TipoMovimento::PAGAMENTO, 'Campagne Meta · lead gen', '350.00', '22', 'Marketing', $banca, 'Carta', null, null],
            [3, \App\Enum\TipoMovimento::PAGAMENTO, 'Utenze e connettività', '180.00', '22', 'Sede e utenze', $banca, 'Bonifico', null, null],
        ] as [$giorniFa, $tipo, $descr, $imponibile, $iva, $nomeCategoria, $conto, $nomeMetodo, $nomeFornitore, $venditaRef]) {
            $movimento = (new \App\Entity\Movimento())
                ->setData(new \DateTimeImmutable("-{$giorniFa} days"))
                ->setTipo($tipo)->setDescrizione($descr)->setImporto($imponibile)->setIva($iva)
                ->setCategoria($categorie[$nomeCategoria])->setConto($conto)->setMetodo($metodi[$nomeMetodo])
                ->setFornitore(null !== $nomeFornitore ? $fornitori[$nomeFornitore] : null)
                ->setVendita($venditaRef);
            $manager->persist($movimento);
            $movimenti[$descr] = $movimento;
        }

        // Piano pagamenti e costi della pratica demo (le righe «fatte» agganciano il loro movimento)
        $vendita
            ->addRigaPagamento((new \App\Entity\PagamentoVendita())
                ->setDescrizione('Acconto 25%')->setImporto('800.00')
                ->setScadenza(new \DateTimeImmutable('-10 days'))
                ->setIncassato(true)->setDataIncasso(new \DateTimeImmutable('-10 days'))
                ->setConto($banca)->setMetodo($metodi['Bonifico'])
                ->setMovimento($movimenti['Acconto 25% · Crociera Mediterraneo'])
                ->setOrdine(0))
            ->addRigaPagamento((new \App\Entity\PagamentoVendita())
                ->setDescrizione('Saldo')->setImporto('2400.00')
                ->setScadenza(new \DateTimeImmutable('+30 days'))
                ->setOrdine(1))
            ->addRigaCosto((new \App\Entity\CostoVendita())
                ->setDescrizione('Acconto fornitore crociera')->setImponibile('1390.00')->setIva('0')
                ->setFornitore($fornitori['Giramondo Tour Operator'])
                ->setPagato(true)->setDataPagamento(new \DateTimeImmutable('-8 days'))
                ->setConto($banca)->setMetodo($metodi['Bonifico'])
                ->setMovimento($movimenti['Acconto fornitore crociera'])
                ->setOrdine(0))
            ->addRigaCosto((new \App\Entity\CostoVendita())
                ->setDescrizione('Saldo fornitore crociera')->setImponibile('1390.00')->setIva('0')
                ->setFornitore($fornitori['Giramondo Tour Operator'])
                ->setScadenza(new \DateTimeImmutable('+20 days'))
                ->setOrdine(1));

        // ---- Libreria destinazioni (immagini demo in public/uploads/destinazioni) ----
        $dest = [];
        foreach ([
            ['Santorini', 'santorini.jpg', 'Isola delle Cicladi, celebre per i tramonti di Oia.'],
            ['Mykonos', 'mykonos.jpg', 'Vita notturna, spiagge e i mulini a vento.'],
            ['Maldive', 'maldive.jpg', 'Atolli, resort overwater e mare cristallino.'],
            ['Roma', 'roma.jpg', 'La città eterna: storia, arte e buona cucina.'],
            ['New York', 'new-york.jpg', 'La città che non dorme mai.'],
        ] as $d) {
            $destinazione = (new Destinazione())->setNome($d[0])->setImmagine($d[1])->setDescrizione($d[2]);
            $manager->persist($destinazione);
            $dest[$d[0]] = $destinazione;
        }

        // ---- Cataloghi tipologie e temi (seed dalle voci predefinite; immagini a cura dell'operatore) ----
        foreach (TipologiaViaggio::cases() as $t) {
            $manager->persist((new Tipologia())->setNome($t->label()));
        }
        foreach (TemaViaggio::cases() as $t) {
            $manager->persist((new Tema())->setNome($t->label()));
        }

        // ---- Offerte demo ----
        $offerte = [
            ['Maldive da sogno', '7 notti in resort overwater', 'Maldive', '1990.00', '7 notti', '+70 days', "Volo, transfer in idrovolante e soggiorno all inclusive in overwater bungalow. Snorkeling nella barriera corallina incluso."],
            ['Capodanno a New York', '5 notti nella Grande Mela', 'New York', '1490.00', '5 notti', '+40 days', "Volo, hotel a Manhattan e tour della città. Vivi il countdown più famoso del mondo a Times Square."],
            ['Grecia: Cicladi in libertà', 'Santorini & Mykonos', 'Santorini', '990.00', '8 giorni', '+90 days', "Voli, traghetti tra le isole e hotel con colazione. Tramonti di Oia e spiagge di Mykonos."],
        ];
        $offertaByTitolo = [];
        foreach ($offerte as $o) {
            $offerta = (new Offerta())
                ->setTitolo($o[0])->setSottotitolo($o[1])
                ->setDestinazione($dest[$o[2]] ?? null)
                ->setPrezzoDa($o[3])->setDurata($o[4])
                ->setValidoAl(new \DateTimeImmutable($o[5]))
                ->setDescrizione($o[6]);
            $manager->persist($offerta);
            $offertaByTitolo[$o[0]] = $offerta;
        }

        // ---- Tour operator censiti (il logo compare nelle visual dell'offerta) ----
        $giramondoTo = (new \App\Entity\TourOperator())->setNome('Giramondo Tour Operator');
        $manager->persist($giramondoTo);
        $manager->persist((new \App\Entity\TourOperator())->setNome('Alpitour World'));
        $offertaByTitolo['Maldive da sogno']->setTourOperator($giramondoTo);

        // le campagne lead gen promuovono le offerte tramite landing pubblica /c/{slug}
        $maldive->setOfferta($offertaByTitolo['Maldive da sogno'])->setSlug('maldive-inverno-2026')
            ->setLanding(['cta' => 'Richiedi la quota per le tue date']);
        $nyc->setOfferta($offertaByTitolo['Capodanno a New York'])->setSlug('capodanno-a-new-york');
        $grecia->setOfferta($offertaByTitolo['Grecia: Cicladi in libertà'])->setSlug('estate-grecia-isole');

        // ---- Contenuto digitale programmato (Creator Studio → Agenda) ----
        $dirDigital = __DIR__ . '/../../public/uploads/creator/digital';
        $sorgente = __DIR__ . '/../../public/uploads/destinazioni/maldive.jpg';
        if (is_file($sorgente)) {
            @mkdir($dirDigital, 0775, true);
            @copy($sorgente, $dirDigital . '/demo-maldive-post.jpg');
        }
        $manager->persist((new \App\Entity\ContenutoDigitale())
            ->setTitolo('Post Maldive inverno')
            ->setTipo(\App\Enum\TipoContenutoDigitale::POST)
            ->setOfferta($offertaByTitolo['Maldive da sogno'])
            ->setFile('demo-maldive-post.jpg')
            ->setCaption('Le Maldive come le sogni: overwater, barriera corallina e tramonti infiniti. ✈️🌴')
            ->setDataPubblicazione(new \DateTimeImmutable('+3 days 18:00')));

        // ---- Preventivo con 3 scenari (Economy / Comfort / Luxury) ----
        $prev = (new Preventivo())
            ->setNumero('PRV-2026-0001')
            ->setTitolo('Santorini · 7 notti · Luglio 2026')
            ->setLead($leadByNome['Chiara'])
            ->setStato(StatoPreventivo::INVIATO)
            ->setValidoFino(new \DateTimeImmutable('+20 days'))
            ->setCreatoDa($giulia)
            ->setNote('Coppia + 2 ragazzi. Preferenza vista caldera.');
        $manager->persist($prev);

        $this->scenario($manager, $prev, 'Economy', '12.00', 0, false, [
            ['cat' => CategoriaVoce::VOLO, 'q' => 4, 'costo' => '180.00', 'da' => 'Milano MXP', 'a' => 'Santorini JTR', 'oraP' => '11:20', 'oraA' => '15:05'],
            ['cat' => CategoriaVoce::HOTEL, 'q' => 2, 'costo' => '540.00', 'nome' => 'Hotel Fira Center 3★', 'stelle' => 3, 'tratt' => TrattamentoHotel::COLAZIONE],
            ['cat' => CategoriaVoce::TRANSFER, 'q' => 2, 'costo' => '25.00', 'da' => 'Aeroporto JTR', 'a' => 'Hotel'],
        ]);

        $this->scenario($manager, $prev, 'Comfort', '15.00', 1, true, [
            ['cat' => CategoriaVoce::VOLO, 'q' => 4, 'costo' => '210.00', 'da' => 'Milano MXP', 'a' => 'Santorini JTR', 'oraP' => '09:15', 'oraA' => '13:40', 'note' => 'Volo diretto, bagaglio in stiva incluso'],
            ['cat' => CategoriaVoce::HOTEL, 'q' => 2, 'costo' => '890.00', 'nome' => 'Belvedere Suites', 'stelle' => 4, 'indirizzo' => 'Firá, Santorini 84700, Grecia', 'tratt' => TrattamentoHotel::COLAZIONE, 'dal' => '2026-07-20', 'oraIn' => '14:00', 'al' => '2026-07-27', 'oraOut' => '11:00', 'note' => 'Camera con vista caldera'],
            ['cat' => CategoriaVoce::TRANSFER, 'q' => 1, 'costo' => '90.00', 'da' => 'Aeroporto JTR', 'a' => 'Hotel Belvedere', 'oraP' => '14:00'],
            ['cat' => CategoriaVoce::ESCURSIONE, 'q' => 4, 'costo' => '75.00', 'descr' => 'Tour in caicco al tramonto', 'note' => 'Include aperitivo e bagno nelle sorgenti'],
            ['cat' => CategoriaVoce::ASSICURAZIONE, 'q' => 4, 'costo' => '35.00', 'descr' => 'Assicurazione medico-bagaglio'],
        ]);

        $this->scenario($manager, $prev, 'Luxury', '18.00', 2, false, [
            ['cat' => CategoriaVoce::VOLO, 'q' => 4, 'costo' => '480.00', 'da' => 'Milano MXP', 'a' => 'Santorini JTR', 'oraP' => '09:15', 'oraA' => '13:40', 'note' => 'Classe business'],
            ['cat' => CategoriaVoce::HOTEL, 'q' => 2, 'costo' => '1900.00', 'nome' => 'Katikies Suite 5★', 'stelle' => 5, 'indirizzo' => 'Oia, Santorini 84702, Grecia', 'tratt' => TrattamentoHotel::MEZZA_PENSIONE, 'dal' => '2026-07-20', 'oraIn' => '15:00', 'al' => '2026-07-27', 'oraOut' => '12:00', 'note' => 'Suite con piscina privata'],
            ['cat' => CategoriaVoce::TRANSFER, 'q' => 1, 'costo' => '150.00', 'da' => 'Aeroporto JTR', 'a' => 'Katikies', 'note' => 'NCC privato'],
            ['cat' => CategoriaVoce::ESCURSIONE, 'q' => 4, 'costo' => '260.00', 'descr' => 'Tour privato in yacht'],
            ['cat' => CategoriaVoce::ASSICURAZIONE, 'q' => 4, 'costo' => '60.00', 'descr' => 'Assicurazione all-risk'],
        ]);

        // ---- Diario di viaggio del preventivo (date flessibili) ----
        $tappe = [
            ['giorno' => 1, 'titolo' => 'Volo e arrivo a Santorini', 'descr' => 'Volo da Milano, transfer privato e check-in in hotel con vista caldera.', 'dest' => 'Santorini'],
            ['giorno' => 2, 'giornoA' => 4, 'titolo' => 'Relax e isola', 'descr' => 'Giornate libere tra spiagge vulcaniche, Firá e il celebre tramonto di Oia.', 'dest' => 'Santorini'],
            ['giorno' => 5, 'titolo' => 'Escursione a Mykonos', 'descr' => 'Gita in giornata a Mykonos: mulini a vento, Little Venice e spiagge.', 'dest' => 'Mykonos'],
            ['data' => '2026-07-27', 'titolo' => 'Rientro', 'descr' => 'Transfer in aeroporto e volo di rientro a Milano.', 'dest' => null],
        ];
        $ord = 0;
        foreach ($tappe as $t) {
            $tappa = (new TappaViaggio())
                ->setPreventivo($prev)->setTitolo($t['titolo'])
                ->setDescrizione($t['descr'])->setOrdinamento($ord++);
            if (isset($t['giorno'])) {
                $tappa->setGiorno($t['giorno']);
            }
            if (isset($t['giornoA'])) {
                $tappa->setGiornoA($t['giornoA']);
            }
            if (isset($t['data'])) {
                $tappa->setData(new \DateTimeImmutable($t['data']));
            }
            if ($t['dest'] !== null) {
                $tappa->setDestinazione($dest[$t['dest']]);
            }
            $manager->persist($tappa);
        }

        // ---- Inbox Meta: conversazioni demo (WhatsApp / Messenger / Instagram) ----
        $convWa = (new Conversazione())
            ->setCanale(CanaleMessaggio::WHATSAPP)
            ->setIdEsterno('393391112233')
            ->setNome('Luca Ferrari')->setTelefono('+393391112233')
            ->setLead($leadByNome['Luca']);
        $manager->persist($convWa);
        $this->messaggio($convWa, DirezioneMessaggio::ENTRATA, 'Ciao! Ho visto la vostra offerta per le Maldive, è ancora valida per febbraio?', '-2 hours');
        $this->messaggio($convWa, DirezioneMessaggio::USCITA, 'Ciao Luca! Certo, per febbraio abbiamo ancora disponibilità sul resort overwater. Ti preparo un preventivo?', '-100 minutes', $giulia);
        $this->messaggio($convWa, DirezioneMessaggio::ENTRATA, 'Sì volentieri! Siamo in 2, partenza da Milano.', '-20 minutes');

        $convMsn = (new Conversazione())
            ->setCanale(CanaleMessaggio::MESSENGER)
            ->setIdEsterno('24081234567890123')
            ->setNome('Francesca P.');
        $manager->persist($convMsn);
        $this->messaggio($convMsn, DirezioneMessaggio::ENTRATA, 'Buongiorno, organizzate anche viaggi di nozze in Polinesia?', '-1 day');

        $convIg = (new Conversazione())
            ->setCanale(CanaleMessaggio::INSTAGRAM)
            ->setIdEsterno('17845123456789012')
            ->setNome('viaggi.con.sofia');
        $manager->persist($convIg);
        $this->messaggio($convIg, DirezioneMessaggio::ENTRATA, 'Ho visto il vostro reel su Santorini 😍 quanto costa il pacchetto?', '-3 hours');

        $convEmail = (new Conversazione())
            ->setCanale(CanaleMessaggio::EMAIL)
            ->setIdEsterno('anna.greco@example.com')
            ->setNome('Anna Greco')
            ->setOggetto('Informazioni viaggio Maldive a gennaio')
            ->setLead($leadByNome['Anna']);
        $manager->persist($convEmail);
        $this->messaggio($convEmail, DirezioneMessaggio::ENTRATA, "✉️ Informazioni viaggio Maldive a gennaio\n\nBuongiorno, vorrei qualche informazione in più sul pacchetto Maldive per due persone a gennaio. Che documenti servono? Grazie, Anna", '-5 hours');
        $this->messaggio($convEmail, DirezioneMessaggio::USCITA, 'Buongiorno Anna, per le Maldive basta il passaporto con 6 mesi di validità residua. Le invio il dettaglio del pacchetto in giornata!', '-4 hours', $giulia);

        $manager->flush();

        // genera le attività di nurturing per i lead demo in base al loro stato attuale
        foreach ($leadByNome as $lead) {
            $this->motore->applicaRegole($lead, $lead->getStato());
        }
    }

    private function utente(string $email, string $nome, string $cognome, array $ruoli): Utente
    {
        $u = (new Utente())->setEmail($email)->setNome($nome)->setCognome($cognome)->setRoles($ruoli);
        $u->setPassword($this->hasher->hashPassword($u, 'passpartour'));

        return $u;
    }

    private function campagna(string $nome, FonteLead $fonte, ?string $budget): Campagna
    {
        return (new Campagna())->setNome($nome)->setFonte($fonte)->setBudget($budget)->setAttiva(true);
    }

    private function messaggio(Conversazione $conv, DirezioneMessaggio $dir, string $testo, string $quando, ?Utente $autore = null): void
    {
        $m = (new Messaggio())
            ->setDirezione($dir)->setTesto($testo)
            ->setStato($dir === DirezioneMessaggio::ENTRATA ? 'ricevuto' : 'letto')
            ->setAutore($autore)
            ->setCreatedAt(new \DateTimeImmutable($quando));
        $conv->addMessaggio($m);
        $conv->setAnteprima($testo)->setUltimoMessaggioAt($m->getCreatedAt());
        if ($dir === DirezioneMessaggio::ENTRATA && $conv->getLead() === null) {
            $conv->incrementaNonLetti();
        }
    }

    private function attivita(Lead $lead, TipoAttivita $tipo, string $titolo, Utente $ass, bool $done): Attivita
    {
        return (new Attivita())
            ->setLead($lead)->setTipo($tipo)->setTitolo($titolo)
            ->setAssegnatario($ass)->setCompletata($done)
            ->setDataScadenza($done ? null : new \DateTimeImmutable('+3 days'));
    }

    private function scenario(ObjectManager $m, Preventivo $prev, string $nome, string $markup, int $ord, bool $consigliato, array $voci): void
    {
        $s = (new ScenarioPreventivo())
            ->setNome($nome)->setMarkupPercentuale($markup)
            ->setOrdinamento($ord)->setConsigliato($consigliato);
        $prev->addScenario($s);
        $m->persist($s);

        $i = 0;
        foreach ($voci as $v) {
            $voce = (new VoceCosto())
                ->setCategoria($v['cat'])
                ->setQuantita($v['q'] ?? 1)
                ->setCostoUnitario($v['costo'])
                ->setOrdinamento($i++);
            if (isset($v['descr'])) {
                $voce->setDescrizione($v['descr']);
            }
            if (isset($v['da'])) {
                $voce->setDa($v['da']);
            }
            if (isset($v['a'])) {
                $voce->setA($v['a']);
            }
            if (isset($v['oraP'])) {
                $voce->setOrarioPartenza($v['oraP']);
            }
            if (isset($v['oraA'])) {
                $voce->setOrarioArrivo($v['oraA']);
            }
            if (isset($v['nome'])) {
                $voce->setNomeStruttura($v['nome']);
            }
            if (isset($v['stelle'])) {
                $voce->setStelle($v['stelle']);
            }
            if (isset($v['indirizzo'])) {
                $voce->setIndirizzo($v['indirizzo']);
            }
            if (isset($v['tratt'])) {
                $voce->setTrattamento($v['tratt']);
            }
            if (isset($v['dal'])) {
                $voce->setDataInizio(new \DateTimeImmutable($v['dal']))->setOrarioInizio($v['oraIn'] ?? null);
            }
            if (isset($v['al'])) {
                $voce->setDataFine(new \DateTimeImmutable($v['al']))->setOrarioFine($v['oraOut'] ?? null);
            }
            if (isset($v['note'])) {
                $voce->setNote($v['note']);
            }
            $s->addVoce($voce);
            $m->persist($voce);
        }
    }
}
