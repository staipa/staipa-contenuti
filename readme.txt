=== Staipa Contenuti ===
Contributors: staipa
Tags: shortcode, pagine figlie, categorie, rss, video
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.16.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Blocchi e shortcode per i contenuti, ognuno con il suo interruttore.

== Description ==

Ogni funzione è un modulo che si accende e si spegne in Staipa → Contenuti, dove c'è anche la guida completa di ognuno.

* **Albero delle pagine figlie**: `[child_pages_tree]`
* **Elenco delle categorie**: `[staipa_categories]`
* **Articoli di una categoria**: `[staipa_category categories="12,34" days="7"]`
* **Siti amici**: `[staipa_friend_sites]`
* **Lettore di feed RSS**: `[staipa_rss_feed url="https://sito.it/feed/" items="3"]`
* **Schede video**: `[staipa_video_cards source="playlist" id="..."]`
* **Contenuto a tempo**: `[staipa_timed_reveal at="2026-12-01 10:00"]testo[/staipa_timed_reveal]`
* **Leggi anche**: `[staipa_leggi_anche numero="4" colore="#0b5d8f"]` nella barra laterale degli articoli
* **Compatibilità contenuti Jetpack**: gallerie a mosaico, slideshow, articoli correlati (`[staipa_related]`) e carosello senza Jetpack.
* **Anno e indirizzo**: `[current-year]` (anno in corso) e `[site_url]` (dominio del sito)
* **Parametri dei feed**: `/feed/?rand` (ordine casuale) e `/feed/?count=5` (numero di articoli, fino a 500)
* **Feed in testo semplice**: feed senza HTML, oppure in HTML con `/feed/?html`
* **Hashtag per FS Poster**: `{hashtags}`, `{hashtags_categories}` e `{hashtags_tags}` con le iniziali maiuscole (#PensieroCritico), senza spazi né doppioni
* **Caroselli per FS Poster**: su TikTok le nuove condivisioni usano "Tutti i media allegati" invece della sola immagine in evidenza; le condivisioni in attesa di Instagram e TikTok passano a "Personalizzato" con le sole immagini allegate, senza l'immagine in evidenza in testa (che su Instagram taglia le slide verticali). Impostazioni in Staipa → Caroselli FS Poster
* **Icona Substack**: Substack tra le icone del blocco Icone social, con il suo logo
* **Ritocchi a Feedzy**: riassunto completo, un elemento a caso con `order=rand` in fondo all'indirizzo, descrizione senza HTML

= Interruttore di emergenza =

In wp-config.php: `define( 'STAIPA_SPEGNI', 'contenuti' );` spegne tutto, `define( 'STAIPA_SPEGNI', 'contenuti/schede-video' );` un solo modulo. Più voci separate da virgola; `tutti` spegne tutti i plugin Staipa.

== Installation ==

1. Carica e attiva il plugin: all'inizio tutti i moduli sono spenti.
2. In Staipa → Contenuti accendi i moduli che ti servono.
3. Se avevi i vecchi plugin separati, disattivali e cancellali: i moduli ne usano lo stesso codice, gli stessi shortcode e le stesse impostazioni. Finché un vecchio plugin è attivo, il modulo corrispondente resta fermo.

== Changelog ==

= 1.16.2 =
* Caroselli per FS Poster: legge la rete social dalle sessioni dei canali (dove la tiene FS Poster 8) e considera solo le condivisioni del sito corrente.

= 1.16.1 =
* Caroselli per FS Poster: ricerca più ampia delle tabelle di FS Poster; se non le riconosce, la pagina elenca le tabelle viste con le colonne.

= 1.16.0 =
* Il modulo Carosello su TikTok diventa Caroselli per FS Poster: le condivisioni in attesa delle reti scelte (di serie Instagram e TikTok) passano a "Personalizzato" con le sole immagini allegate, senza l'immagine in evidenza in testa. Controllo ogni 5 minuti e dopo ogni salvataggio; pagina con impostazioni e stato in Staipa → Caroselli FS Poster.

= 1.15.0 =
* Nuovo modulo Icona Substack: Substack tra le icone del blocco Icone social, con il suo logo (WordPress 6.9 o successivo).

= 1.14.0 =
* Lettore di feed RSS: nuove opzioni titolo="…" (titolo della sezione, mostrato solo se ci sono articoli) e se_vuoto="" (niente messaggio quando il feed è vuoto).

= 1.13.0 =
* Lettore di feed RSS: nuova opzione togli_titolo="true", che toglie il titolo quando il testo dell'articolo lo ripete all'inizio.

= 1.12.0 =
* Lettore di feed RSS: nuova opzione stile="schede" (ogni articolo in una scheda, con titoli più piccoli dei titoli della pagina) e togli_inizio="…" (toglie una frase, es. la firma, se il testo dell'articolo comincia così).

= 1.11.0 =
* Nuovo modulo Carosello su TikTok per FS Poster: le condivisioni TikTok create da FS Poster usano tutte le immagini allegate all'articolo invece della sola immagine in evidenza.

= 1.10.2 =
* Albero delle pagine figlie: descrizioni più lunghe se non indichi word_limit (circa 100 parole, 80 se la pagina ha un riassunto).

= 1.10.1 =
* Albero delle pagine figlie: corretto un </div> di troppo che faceva uscire le schede dal contenitore; gli a capo dentro un paragrafo diventano spazi.

= 1.10 =
* Albero delle pagine figlie: nuova grafica a schede (immagine a sinistra, sotto il titolo su telefono), riassunto della pagina sotto il titolo e inizio del testo diviso in paragrafi come nella pagina, al posto di un unico blocco di 500 parole. Senza word_limit mostra circa 50 parole (100 dalla 1.10.2); titoli e link prendono sempre il colore dei link del tema.

= 1.9.2 =
* Lettore di feed RSS: con ricorda="true" gli articoli restano salvati anche senza filtro (per il feed di una pagina autore che mostra solo gli ultimi).

= 1.9.1 =
* Lettore di feed RSS, testo semplice: le parole di paragrafi diversi non si attaccano più.

= 1.9 =
* Lettore di feed RSS: nuova opzione filtra="…" che mostra solo gli articoli con quella frase nel titolo o nel testo; gli articoli trovati restano salvati sul sito anche quando escono dal feed (per raccogliere i propri pezzi in una pubblicazione con più autori, es. una newsletter Substack).

= 1.8 =
* Nuovo modulo Hashtag per FS Poster: hashtag leggibili (iniziali maiuscole, niente spazi, apostrofi o simboli) e nessun doppione nello stesso messaggio.

= 1.7 =
* Le impostazioni sono nel menù **Staipa** della barra laterale dell'amministrazione (Staipa → …), che si apre su Staipa Git Updater. I vecchi indirizzi in Impostazioni e Strumenti portano alla pagina nuova; dopo il salvataggio compare di nuovo "Impostazioni salvate".

= 1.6.1 =
* Feed in testo semplice: i filtri si agganciano dopo tema e plugin, così nessun altro filtro rimette i tag HTML (es. il paragrafo intorno al riassunto).

= 1.6 =
* Nuovi moduli, presi dal codice che stava in wp-config.php: Anno e indirizzo (`[current-year]`, `[site_url]`), Parametri dei feed (`?rand`, `?count`), Feed in testo semplice (`?html`), Ritocchi a Feedzy.
* `[site_url]` prende il dominio da Impostazioni → Generali invece che dalla richiesta; `?count` va da 1 a 500 e il limite vale solo per l'elenco del feed.

= 1.5 =
* Lettore di feed RSS: il contenuto dei feed esterni passa anche da wp_kses_post prima di essere mostrato; il file del modulo non si può più aprire direttamente.

= 1.4 =
* I fogli di stile di Albero e Articoli di una categoria hanno come versione la data del file: dopo un aggiornamento Cloudflare e i browser non tengono la copia vecchia.

= 1.3 =
* Albero delle pagine figlie: il foglio di stile non fissa più colori (prima link blu e bordi viola): link nel colore del tema, bordi e separatori derivati dal colore del testo.

= 1.2 =
* Albero delle pagine figlie: senza link_color i link prendono il colore del tema (prima un blu fisso, poco leggibile e fuori tema su altri siti); separatore nel colore del testo.
* uninstall.php: alla disinstallazione si cancellano impostazioni, cache e miniature dei video.

= 1.1 =
* Nuovo modulo Leggi anche (era uno snippet WPCode di staipa.it), con numero, titolo e colore come attributi.

= 1.0 =
* Prima versione: riunisce Staipa Child Pages Tree 1.3, Categories Shortcode 1.10, Custom Category Block 1.7, Friend Sites Shortcode 1.5, RSS Feed Reader 3.6, Video Cards (Local) Classic 1.2.0, Timed Reveal 1.1 e Dopo Jetpack 1.0.2.
