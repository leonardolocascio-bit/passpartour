# Analisi del portale Sirius (GiraMondo Viaggi)

Analisi del 17/11/2026, fatta navigando in sola lettura con l'utenza dell'agenzia **PASSPARTOUR VIAGGI**
su `https://www.giramondo.travel/sirius/app/`. Non sono state compilate form né premute azioni:
niente logout, niente SSO verso XPLORA, niente invio degli auguri di compleanno. Eccezione: nel percorso «Entrati»
è stato aperto a mano l'URL del passo successivo (`step20&visita`, Albania); il server l'ha rifiutato con «link non
valido… operazione non eseguita». Conviene comunque controllare in Statistiche Entrati che non risulti nulla.

---

## 1. Cos'è Sirius

Sirius è l'**intranet della rete in franchising GiraMondo**. Ogni agenzia affiliata ci trova:

- gli **strumenti operativi** (prenotazioni sui portali dei tour operator, pratiche e fatture, preventivi grafici);
- il **know-how della rete** (Destination Center, Climate Control, Link utili, corso di formazione, schede tecniche);
- il **marketing centralizzato** (Social Flash, Social Center, loghi, lead che la sede gira all'agenzia);
- il **controllo di gestione** chiesto dalla sede («Entrati» = contatti in entrata, «Gestionale» = fatturato settimanale).

La logica di fondo: **la sede produce i contenuti e i dati, le agenzie li consumano e restituiscono i numeri**
(entrati e fatturato), che servono alla sede per misurare la rete.

## 2. Architettura tecnica

| Aspetto | Cosa si vede |
|---|---|
| Server | PHP classico, **una pagina `.php` per sezione** (`scelte.php`, `polaris2.php`, `preventivi.php`…), HTML generato lato server. |
| Routing | Query string "a flag": `climate.php?mese_01`, `entrati.php?turismo`, `preventivi.php?page=emessi`, `scelte.php?id=11`. |
| Front-end | jQuery 3.7.1 + jquery-migrate, **Bootstrap 5.3** con livelli di compatibilità BS4 (`gm-bs4-compat.css`, `gm-bs-compat.js`): migrazione da un tema BS4 ancora in corso. |
| Librerie | DataTables (con export Excel/PDF/stampa), SweetAlert2, Toastr, Summernote (editor), Select2/Selectize, Inputmask, Cropper, html2canvas, Owl Carousel, QRCode, FileSaver, Pace, WOW. Librerie comuni in `/gm-lib/`. |
| Dati in pagina | Alcune sezioni hanno uno **JS generato da PHP** (`scelte.js.php`, `climate.js.php`, `entrati-turismo.js.php`, `index.js.php`) che porta i dati già pronti: per esempio `scelte.js.php` (62 KB) contiene un array `aree` con l'HTML delle 275 destinazioni, filtrato lato client dal campo «Cerca». |
| AJAX | Concentrato nei moduli pesanti: Polaris (`polaris_ajax.php`, `include/ajax_polaris.php`, `polaris2_pdf.php`, 17 chiamate), Eventi (13), Shop (7, carrello), Gestionale (`ajax/ajax_gestionaleNew.php`). Il resto è lettura server-side. |
| Sicurezza | I passaggi dei wizard sono protetti: aprire a mano un URL di passo intermedio dà «link non valido… operazione non eseguita» (il meccanismo non è stato verificato). Login con sessione PHP, logout via `login.php?a=logout`. |
| Layout | Sidebar sinistra fissa (nome utente, logo «BLU GiraMondo», agenzia, menu), barra in alto con logo SIRIUS e icone rapide, area centrale `col-xs-12 main`. Tema blu notte con accenti verdi, arancio e ciano. C'è un selettore colori («Clicca sui colori per personalizzare»). |

**Barra in alto (icone):** Compleanni Clienti (`client_birth_mail.php`), Pagamenti in sospeso (`payment.php`,
con contatore), Instagram e Facebook dell'agenzia, Impostazioni, Uscita. Dal menu utente si arriva anche a
«Messaggi Web» (`clienti_web.php`) e al Profilo.

**Avvisi globali in cima alle pagine:** banner arancio (es. «Configurazione Polaris da completare»: mancano
Licenza/SCIA/SUAP, RC, Fondo di garanzia, IBAN), la novità «Sirius Alert» e, nel menu, «Warning Gestionale».

## 3. Mappa del menu e funzioni

### 3.1 Destination Center (`scelte.php`), la pagina da cui siamo partiti

**Lista (`scelte.php`)** — titolo «Destination Center – Ricerca il Fornitore Migliore per una Destinazione».
Campo «Cerca Destinazione» e griglia a due colonne di **275 destinazioni** in ordine alfabetico. Non sono solo
nazioni: ci sono anche sotto-aree e prodotti («CINA – HONG KONG», «GRECIA – MYKONOS», «CARAIBI – CROCIERE»,
«CROCIERE FLUVIALI EUROPEE», «ITALIA – PUGLIA»). La ricerca filtra lato client (evento `keyup` su `#search`
dentro `#aree`).

**Dettaglio (`scelte.php?id=11` = ARUBA)** — «Fornitori consigliati per ARUBA», pulsante «INDIETRO»
(`history.back`) e due colonne:

- **sinistra:** l'elenco dei **fornitori consigliati** (componente Bootstrap *media*: logo tondo 50 px, nome
  e due paragrafi oggi vuoti per descrizione e note). Per Aruba sono «Costruzione Pacchetti (GoGlobal/6Tour/Hotelston
  + Space Center)» e «Alpitour». **Non sono cliccabili**: è un'indicazione, non un collegamento al portale;
- **destra:** il **voto climatico mese per mese da 1 a 10** (Aruba: 10 da gennaio ad aprile, 9 da maggio ad
  agosto, 8 da settembre a novembre, 9 a dicembre). È disegnato due volte: una tabella con `<progress>` e una
  lista nascosta (`list-unstyled hidden`); per Aruba tutte le voci sono `bg-success`.

**Logica:** per ogni destinazione la sede tiene due cose, **i fornitori raccomandati** (la rete indirizza
l'agenzia verso i partner convenzionati, compresi i pacchetti dinamici fatti con i propri strumenti) e
**12 voti climatici**. La pagina risponde alla domanda «il cliente vuole andare lì: con chi prenoto, e il
periodo va bene?».

### 3.2 Climate Control (`climate.php`)

Si appoggia sulla **stessa matrice destinazione × mese**, letta dal lato opposto:

- **Lista:** 12 card fotografiche, una per mese;
- **Mese (`climate.php?mese_01`):** «Destinazioni Migliori per il Periodo di GENNAIO», legenda a 10 colori
  (10–8 verde, 7–5 arancio, 4–2 rosso, 1 nero), campo di ricerca e **tutte le destinazioni ordinate dal voto
  più alto al più basso**, colorate per fascia.

Risponde a «il cliente vuole partire a gennaio: dove lo mando?». Climate e Destination Center sono le due
facce dello stesso dato.

### 3.3 Prenotazioni (`prenotazioni.php`)

«Dashboard Prenotazioni»: una **griglia di loghi dei fornitori** su colonne per categoria (**Trasporti, Hotel,
Ancillari, Mare Italia, Mare Mondo, Tour**). Ci sono GiraMondo, MSC, Hotelston, Ryanair, Wizz, easyJet,
Traghetti GDS, GetYourGuide, HeyLight, Alpitour, TH, OTA, Boscolo, Creo, Atitur, Sand, Avoris,
Kompas, Caldana e altri. Ogni logo ha un'icona «i» con le informazioni e alcuni una ★ (significato non verificato). Ci sono una
ricerca per nome e un «+» per aggiungere un fornitore.

Modali: **«Inserisci link di prenotazione»**, **«Inserisci credenziali per: …»** (dal titolo: le credenziali del portale di ogni fornitore; modale non aperta) e **«Contratto»**. In pratica è un **launcher dei portali
B2B** con le credenziali inserite dall'agenzia (dedotto dai titoli delle modali). La variante `?categorizzazione` riordina
la stessa griglia.

### 3.4 Polaris (`polaris2.php`): il gestionale delle pratiche

È il modulo più pesante (≈78 KB di JS, 17 chiamate AJAX, generazione PDF).

- **Azioni:** Crea Pratica, Crea Fattura, **XML** (fatturazione elettronica) e scorciatoie a icone;
- **Stati della pratica:** in Lavorazione · da Dividere · Archiviate · Cancellate;
- **Filtri:** tipo pratica **74-ter / 74-ter senza contratto / Intermediazione / Intermediazione senza
  contratto / Biglietteria / Servizio singolo** e anno (anno corrente o ultimi 12 mesi);
- **Tabella:** Pratica, Tipo, Contraente e Partecipanti, 🛬, Dal–Al, Totale pratica, Voucher, Da saldare,
  Data saldo, Destinazione;
- **Avvisi lampeggianti** sulle scadenze (`dt_expired`, `dt_holiday_expired`);
- **Nel codice:** calcolo del codice fiscale con il database dei comuni, calcolo dei prezzi dei servizi
  (`sevices_price_calcolate`), giorni e notti, «da dividere» (`check_invoice_divide`: fatture divise tra più
  intestatari), upload di allegati, export DataTables.

Per questa agenzia la tabella è vuota: Polaris non è ancora usato e la configurazione è incompleta (vedi il banner).

### 3.5 Commercialista (`polaris_accountants.php`)

È una vista di Polaris per lo studio contabile: pratiche **da Evadere / Evase**, la rubrica degli
**indirizzi email del commercialista** (Riferimento + email; quella dell'agenzia viene aggiunta in automatico),
allegati per pratica (`polaris_allegati.php`) e la selezione delle email a cui mandarle. Serve a passare
documenti e pratiche al commercialista.

### 3.6 Preventivi (`preventivi.php`)

È un **generatore di preventivi grafici** (un'immagine o una pagina da mandare al cliente), non un preventivo
con il dettaglio dei costi:

- Titolo con **font decorativo a scelta** (Calibri, Parisienne, Lovers Quarrel, Satisfy, Mangsi, Oregano);
- Foto: caricata (con modale di ritaglio, Cropper), presa dall'archivio cercando per nome file, oppure
  «senza foto»;
- Nome cliente, data del viaggio, quota a persona (facoltativa);
- **Lingua:** IT/EN/FR/ES/DE;
- Testo libero (Summernote);
- **Sfondo/tema:** Bianco, Spiaggia, Palma, Montagna, Crociera;
- Resa con html2canvas e canvas2image, cioè un'immagine da mandare su WhatsApp o social;
- **Preventivi Emessi** (`?page=emessi`): archivio per anno con Creato il / Agente / Titolo / Cliente / Comandi.

### 3.7 Entrati (`entrati.php`), il registro dei contatti in entrata

Ogni contatto che arriva in agenzia va registrato con un **wizard a passi**:

1. **Tipo:** Turismo · Biglietteria · Altre vendite (tre tab grandi);
2. **Destinazione:** quattro colonne per continente (Europa, Americhe, Africa, Asia e Oceania), ognuna con la
   sua ricerca (`id_continente`, `id_nazione`, `step10`);
3. **Canale:** «L'entrato era una Telefonata o una Visita o un Social?» (`step20&telefonata|visita|social`);
4. il passo successivo, aperto a mano, è stato rifiutato: i passi oltre non sono stati visti.

**Statistiche Entrati (`statistiche.php`):** vista «Generiche» per anno, mese e agente; vista «Avanzate»
con confronto «Entrati ORA» tra due date. La variante **Bicycle** (`?bicycle`) è un pannello dedicato.

**Logica:** misura la **domanda**, cioè quante richieste arrivano, su quali destinazioni e da quale canale,
anche quando non diventano vendita. È il primo gradino dell'imbuto commerciale che la sede controlla.

### 3.8 Gestionale (`gestionaleNew.php`)

**Inserimento settimanale** del venduto («Inserimento dati gestionale: 45ª settimana dal 02/11 al 08/11»)
su tre linee: **Turismo, Biglietteria aerea, Altre vendite**, ognuna con importo e numero di pratiche.
Tabella annuale per settimana (Settimana 01 … 52) con Totale e **Totale progressivo**, filtro per agente e
**confronto con l'anno precedente**. Se manca l'inserimento compare «Warning Gestionale» nel menu.

### 3.9 Messaggistica e lead

- **Home / Messaggi (`index.php`):** 892 messaggi della sede (bacheca/news), con ricerca e paginazione da 25;
- **Messaggi WhatsApp (`messaggi.php`):** 555 messaggi, stessa struttura (il broadcast WhatsApp della rete);
- **Messaggi ricevuti dal web (`clienti_web.php`):** «i clienti generati per voi dalla SEDE», cioè i **lead
  dal sito GiraMondo** girati all'agenzia: Data/Ora, Nome Cognome, Comune, Provincia, Telefono, Testo;
- **Compleanni clienti:** icona nella barra in alto che porta agli auguri via email.

### 3.10 Marketing

| Sezione | Contenuto |
|---|---|
| **Social Flash** (`social_flash.php`) | 73 offerte flash pronte da pubblicare, con ricerca. |
| **Social Center** (`social_center.php`) | Libreria di **Reels**: per mese (Destinazioni Novembre/Ottobre 2026, 2026 per mese/clima), per tema (Top 5 invernali, Itinerari nascosti, Safari, Location da cinema, Tramonti da cartolina, Isole più belle…), Reels Social Flash. Caroselli Owl. |
| **Loghi GiraMondo** (`logo_session.php`) | Logo profilo e copertina Facebook, loghi HD. |
| **Eventi** (`eventi.php`) | Liste eventi (liste nozze/viaggio: «I Festeggianti», Data evento), Crea nuovo evento, Eventi passati, **QR code**, sfondi, iscrizioni. In alto c'è un form con **Chiave pubblica / Chiave privata** (probabilmente il gateway di pagamento per le quote). |
| **Travel Gift** (`travelgift.php`) | Buoni regalo viaggio: N. pratica, Mittente, Destinatario, Emissione, Scadenza, Importo, Testo; Attivi/Archiviati. |

### 3.11 Formazione e utilità

- **On Demand (`ondemand.php`):** video-pillole e webinar (USA per stato, MSC, TH Resorts, Frigo Assicurazioni,
  HeyLight finanziamenti, mini-serie contabilità per Traghetti GDS / GetYourGuide / MSC, Biglietteria tecnica);
- **Corso Formazione (`preview.php`):** percorso a lezioni: Space Center (configurazione, ricerca, opzione ed
  emissione del volo), Biglietteria tecnica (cambi, SSR, DOCS, rimborsi, tariffe), charter, low cost, visti,
  traghetti, «Le 10 regole», tour operator e cataloghi;
- **Schede Tecniche (`preview.php?schede_tecniche`, NEW):** schede di destinazione (Maiorca, Minorca, Formentera,
  Mykonos, Sharm, Marsa Alam, Fuerteventura, Lanzarote, Santo Domingo, Zanzibar…);
- **Link utili (`utility.php`):** Viaggiare Sicuri, visti, ESTA/ETA, passaporto, minori, Flight Radar, scioperi,
  condizioni generali dei pacchetti, modulo informativo, transfer e traghetti utili;
- **XPLORA (`__sso.php`):** accesso **single sign-on** a un sistema esterno (non aperto).

### 3.12 Amministrazione agenzia

- **Profilo (`profilo.php`):** tre tab: *Profilo personale* (anagrafica, contatti, password, foto, timeline),
  *Profilo agenzia* (ragione sociale, P.IVA, sede legale e negozio, comune/CAP/provincia, orari, email/tel/fax,
  link social) e *Sirius Alert* (quali avvisi ricevere, a checkbox);
- **GM Shop (`shop.php`):** catalogo di 25 prodotti di materiale (cataloghi, gadget…) con quantità, carrello
  AJAX, peso e spedizione;
- **Pagamenti (`payment.php`):** pagamenti verso la sede **da effettuare / effettuati** (importo, scadenza,
  descrizione), con il contatore nella barra in alto.

## 4. Logica costruttiva: i pattern ricorrenti

1. **Una pagina per sezione, varianti via query string.** Lista e dettaglio stanno nello stesso file
   (`scelte.php` / `scelte.php?id=11`).
2. **Dati centrali della sede, letti dalle agenzie.** Destinazioni, voti climatici, fornitori consigliati,
   contenuti social, corsi e link sono tutti curati dalla sede; l'agenzia li legge e basta.
3. **Una matrice letta da due lati.** Destinazione × mese: Destination Center la legge per destinazione,
   Climate Control per mese.
4. **Ricerca lato client** sui cataloghi (destinazioni, link, corsi): tutto in pagina, filtro con `keyup`.
5. **Wizard a passi** per i dati che la sede vuole affidabili (Entrati): poche scelte grandi, un clic
   per passo, adatto al banco mentre si parla col cliente.
6. **Reporting obbligatorio e solleciti.** Entrati e Gestionale settimanale alimentano le statistiche di rete;
   banner e «Warning» spingono l'agenzia a completare.
7. **DataTables ovunque** per gli elenchi operativi (pratiche, preventivi, gift, pagamenti, lead web), con
   export.
8. **Sistema stratificato:** BS4 portato a BS5 con shim di compatibilità, jQuery con migrate, `polaris2.php`
   (seconda versione) e `gestionaleNew.php`. Il portale è cresciuto per moduli aggiunti nel tempo.

## 5. Punti deboli osservati

- **Dati presentati due volte** (tabella + lista nascosta) e HTML dentro array JS da 62 KB: pesante e poco
  manutenibile.
- I **fornitori consigliati non portano da nessuna parte**: niente link al portale di Prenotazioni, contatti o
  condizioni, e i campi descrizione sono vuoti.
- **Destinazioni non omogenee:** nazioni, regioni, isole, prodotti (crociere) e tipi di viaggio (TOUR) nella
  stessa lista; due «Entrati» usano un'altra anagrafica, con un'altra granularità.
- **Credenziali dei TO salvate nel portale:** comodo, ma è un dato sensibile (dedotto, modale non aperta).
- **Doppio inserimento:** il Gestionale settimanale si compila a mano anche quando le pratiche esistono già
  in Polaris.

## 6. Confronto con Passpartour CRM

| Sirius | In Passpartour CRM oggi | Osservazione |
|---|---|---|
| Destination Center (fornitori consigliati per destinazione) | `Destinazione` (nome, immagine, descrizione), `Fornitore`, `TourOperator` **senza legame tra loro** | Collegare destinazione → fornitori/TO consigliati darebbe la stessa risposta, ma cliccabile fino alla scheda del fornitore. |
| Climate Control (voto 1–10 × 12 mesi) | Assente | Basterebbero 12 voti sulla `Destinazione` per suggerire il periodo nel preventivo e scegliere i contenuti del mese. |
| Entrati (domanda per tipo/destinazione/canale) | `Lead` con `FonteLead`, destinazione, periodo | Il CRM ha già un dato più ricco; mancano solo le statistiche di Sirius (per mese, agente, canale) nella dashboard. |
| Gestionale settimanale | `Vendita` (importo, costo fornitore, margine) | Il totale settimanale per linea (Turismo / Biglietteria / Altro) si potrebbe **calcolare** dalle vendite invece di riscriverlo a mano. |
| Polaris (pratiche 74-ter/intermediazione, fattura, XML) | `Vendita` con pipeline e pagamenti | Polaris resta il gestionale fiscale della rete; il CRM non deve duplicarlo (stesso criterio di BILLICON: fiscale da una parte, analitico dall'altra). |
| Preventivi grafici | `Preventivo` + scenari + PDF, Impaginatore, Creator Studio | Il CRM è già più avanti (costi, scenari, PDF); Sirius fa solo l'immagine. |
| Prenotazioni (launcher portali TO) | `TourOperator` (nome + logo) | Un link al portale per ogni TO è utile; **le credenziali è meglio non custodirle** nel CRM. |
| Messaggi dal web (lead dalla sede) | Intake lead: webhook, CSV, manuale | Potrebbero entrare come fonte «Sede GiraMondo» (per CSV, o a mano finché non c'è un export). |
| Social Flash / Social Center | Archivio contenuti, Media kit, catalogo WhatsApp | Stesso ambito, il CRM l'ha già coperto. |

---

*Fonti: pagine e script del portale lette dal browser con la sessione già aperta dell'utente; nessuna
modifica rilevata (vedi l'eccezione in testa).*
