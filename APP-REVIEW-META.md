# App Review Meta — materiale per la pratica

> **AGGIORNAMENTO 30/11/2026 (pomeriggio): pratica Tech Provider AVVIATA su decisione
> dell'utente** (serve per i Direct Instagram del pubblico: Meta li consegna solo ad
> app passate dal "controllo", e il controllo oggi richiede lo status Tech Provider).
> Submission id 1471953520931524, compilata insieme nel pannello: 11 blocchi «Uso
> consentito» con descrizioni EN e conformità ✓ (pages_messaging con pagina di test e
> istruzioni; instagram_manage_messages con dicitura «own Instagram business account»),
> questionario «Gestione dei dati» ✓ (titolare: **Passpartour S.r.l.**, Italia —
> per le future app create da Publi il titolare sarà **Publi S.r.l.**; responsabile:
> Hetzner Online GmbH, Germania, servizi cloud; richieste autorità: mai fornite,
> prassi = controllo legalità + minimizzazione), piattaforma Website
> https://stagingest.passpartourviaggi.com aggiunta, istruzioni revisore con account
> reviewer@passpartour.local (ricreato; credenziali in var/reviewer-credenziali.txt).
> RISOLTI IN SERATA: basic auth → creata utenza dedicata `reviewer` nel proxy
> (Caddyfile + REVIEWER_PASSWORD_HASH in proxy.env; credenziali complete in
> var/reviewer-credenziali.txt, già inserite nei campi della pratica);
> **icona** → il "bug" era il validatore Meta che RIFIUTA LO SFONDO BIANCO
> (il widget delle impostazioni di base non mostrava l'errore): rigenerata
> 1024×1024 con sfondo TRASPARENTE via PHP GD dal logo stacked → accettata,
> passo «Impostazioni dell'app» verde. Upload nei modali Meta senza picker
> nativo: patchare HTMLInputElement.prototype.click per catturare l'input
> creato al volo, appenderlo al DOM e usare file_upload dell'estensione.
> SCREENCAST PRONTO (30/11 pomeriggio): registrato dal CRM live (GIF del
> browser → MP4 via ffmpeg, 73s, 1280px, h264+aac 30fps) — file in
> `~/Desktop/screencast-passpartour-crm.mp4` e `var/screencast-std.mp4`;
> inviato anche in chat. Contenuto: inbox → risposta WhatsApp → card
> offerta dal catalogo (sbloccata: serviva `app:catalogo:sincronizza` DAL
> COLLAUDO, gli id retailer erano quelli del DB locale; le voci nuove
> diventano attive dopo ~6 minuti) → risposta Messenger.
> ULTIMO PASSO RIMASTO: caricare l'MP4 sugli 11 blocchi «Uso consentito»
> della submission — il widget video di Meta accetta SOLO il file picker
> nativo (gli inserimenti programmatici falliscono con errore generico),
> quindi servono gli 11 click dell'utente davanti al Mac: per ogni blocco
> «Inizia» → «Carica file» → scegliere l'MP4 → Salva. Poi rilettura e
> «Invia per l'analisi» (click dell'utente).

> **ESITO (30/11/2026): APP PUBBLICATA SENZA APP REVIEW.** La pratica descritta
> sotto NON è servita: l'Advanced Access (e la relativa review) riguarda le app
> che gestiscono risorse di **altri** business, e oggi Meta la vincola allo
> status di **Tech Provider** — scelta DEFINITIVA, rifiutata consapevolmente
> (il CRM lavora solo sulla pagina del proprio business verificato, dove basta
> l'accesso standard). Fatto invece, dal pannello, insieme all'utente:
> Impostazioni di base completate (privacy URL, URL cancellazione dati —
> il validatore accetta solo `/privacy`, rifiutava percorsi più lunghi —,
> dominio `passpartourviaggi.com`, categoria Aziende e Pagine, email) e
> **interruttore su Live** («app disponibile per tutti»). Code rimaste:
> l'upload dell'**icona** falliva lato Meta («Impostazioni salvate, ma non è
> stato possibile salvare l'icona», con PNG e JPEG: pannello buggato quel
> giorno — file pronti sulla Scrivania, da ritentare) e l'account
> `reviewer@passpartour.local` sul collaudo, da eliminare perché non più
> necessario. Il resto del documento resta come riferimento storico.

Obiettivo: ottenere l'**Advanced Access** sui permessi di messaging dell'app
**PASSPARTOUR CRM DEF** (ID 1408622660597944, business Iconapubli, già
verificato) e portare l'app in modalità **Live**, così Messenger e Instagram
Direct dei clienti veri arrivano nell'inbox del CRM. WhatsApp funziona già
senza review (numero proprio, WABA del business).

Stato: canali collaudati su stagingest il 12/11/2026 (WhatsApp +39 351 489 8586,
Messenger, Instagram Direct, nei due sensi). Ricontrollato via Graph API il
30/11/2026: token pagina e token di sistema **permanenti e validi**, webhook
attivi su tutti e tre gli oggetti, WhatsApp in piena operatività (30
conversazioni reali); Messenger/IG fermi ai soli test interni → l'unico blocco
è la modalità Sviluppo, cioè esattamente ciò che questa pratica rimuove.

## Permessi da richiedere

| Permesso | A cosa serve nel CRM |
|---|---|
| `pages_messaging` | ricevere e rispondere ai Messenger della pagina Passpartour Viaggi |
| `instagram_manage_messages` | ricevere e rispondere ai Direct dell'account IG collegato |
| `Business Asset User Profile Access` (funzione) | mostrare il nome del contatto al posto del PSID |

`pages_manage_metadata` è già usato (sottoscrizione webhook) e va incluso se
Meta lo richiede nel flusso; lo stesso vale per `instagram_basic`, che Meta
spesso aggiunge come dipendenza di `instagram_manage_messages`. Testi brevi
pronti per entrambi:

> `pages_manage_metadata`: Used to subscribe our own Facebook Page to the
> app's webhooks, so that Messenger messages reach our CRM inbox.

> `instagram_basic`: Required as a dependency of instagram_manage_messages: we
> use it to identify the Instagram account linked to our Page and show the
> sender's profile name in our inbox.

I permessi WhatsApp **non** richiedono review per l'uso sul numero proprio.

## Prerequisiti nelle impostazioni di base dell'app (da completare PRIMA di inviare)

Impostazioni app → Di base:

- **URL dell'informativa sulla privacy**: `https://stagingest.passpartourviaggi.com/privacy`
  (pagina pubblica servita dal CRM, fuori da login e basic auth; quando il
  gestionale andrà in produzione sostituire con
  `https://gestionale.passpartourviaggi.com/privacy`).
- **Cancellazione dei dati**: scegliere «URL delle istruzioni per
  l'eliminazione dei dati» e indicare
  `https://stagingest.passpartourviaggi.com/cancellazione-dati` (pagina
  dedicata, pubblica, con la procedura completa; in produzione diventerà
  `https://gestionale.passpartourviaggi.com/cancellazione-dati`).
- **Icona dell'app** (1024×1024): usare il pittogramma `public/images/favicon.png`
  riesportato a 1024px su fondo bianco.
- **Categoria**: Business and pages.

## Accesso per il reviewer

Il reviewer di Meta deve poter provare il flusso. Fornire nella pratica:

- URL: `https://stagingest.passpartourviaggi.com/inbox`
- Basic auth del proxy: utente `collaudo`, password: *(quella del cancello di
  staging — NON scriverla qui: si inserisce solo nel form riservato della
  pratica)*
- Login CRM: creare un utente dedicato `reviewer@passpartour.local` con ruolo
  agente e password monouso, da disattivare a review conclusa (NON usare gli
  account demo documentati).

## Testo per la richiesta (EN, da incollare nella pratica)

**Come viene usato `pages_messaging`:**

> Passpartour CRM is the internal management system of Passpartour Viaggi, an
> Italian travel agency. The app powers the agency's unified inbox: messages
> that customers send to the agency's Facebook Page (Passpartour Viaggi) are
> received via webhook and shown to the agency's staff in the CRM inbox, where
> an operator reads them and replies. Replies are sent through the Send API as
> human agent responses within the standard messaging window. Messages are
> used only to handle the customer's travel enquiry; no automation, no
> broadcast, no data resale.

**Come viene usato `instagram_manage_messages`:**

> Same unified inbox: Instagram Direct messages sent to the professional
> Instagram account connected to the Passpartour Viaggi Page are delivered via
> webhook and handled by the agency's staff in the CRM, which is also where
> operators type their replies. Only human responses to customer enquiries.

**Come viene usata `Business Asset User Profile Access`:**

> Used solely to display the sender's name next to the conversation in the
> inbox (instead of a numeric ID), so operators know who they are talking to.

**Istruzioni di riproduzione per il reviewer:**

> 1. Open https://stagingest.passpartourviaggi.com/inbox (HTTP basic auth and
>    CRM credentials provided below).
> 2. Send a Facebook message to the Page "Passpartour Viaggi" (or an Instagram
>    DM to its connected professional account) from your test user.
> 3. Within seconds the conversation appears in the Inbox list; open it.
> 4. Type a reply in the message box and press "Invia": the reply is delivered
>    to the sender on Messenger/Instagram.

## Screencast (da registrare sull'inbox di staging)

Durata 60–90 secondi, senza audio, risoluzione piena. Sequenza:

1. Browser su `stagingest.passpartourviaggi.com/inbox`: si vede l'inbox con i
   tre filtri canale (WhatsApp / Messenger / Instagram Direct).
2. Telefono inquadrato o finestra affiancata: invio di un Messenger alla
   pagina Passpartour Viaggi («Buongiorno, vorrei informazioni su un viaggio»).
3. L'inbox si aggiorna: la conversazione compare con il badge non letti.
4. Click sulla conversazione: si apre il thread con il messaggio appena
   arrivato.
5. L'operatore scrive la risposta e preme Invia.
6. Sul telefono arriva la risposta su Messenger.
7. Ripetere i punti 2–6 con un Direct Instagram (basta una volta sola se la
   pratica lo consente; in caso di dubbio registrare due clip separate).

## Dopo l'approvazione

1. Impostazioni app → in alto: interruttore da «In fase di sviluppo» a **Live**.
2. Verificare che un messaggio da un profilo SENZA ruoli nell'app arrivi in
   inbox (test con un collega non censito).
3. Il filtro dev-mode sparisce: i clienti veri arrivano su tutti e tre i canali.
4. Quando il CRM va in produzione: aggiornare l'URL privacy nelle impostazioni
   di base e il webhook (`/webhook/meta/<token>` su gestionale.) — oppure
   mantenere staging come endpoint fino allo switch definitivo.
