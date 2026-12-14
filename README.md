# Staipa Contenuti

Plugin WordPress che riunisce blocchi e shortcode per i contenuti. Ogni funzione è un **modulo** con il suo interruttore: quelli spenti non vengono caricati.

| Modulo | Shortcode | Cosa fa |
|---|---|---|
| Albero delle pagine figlie | `[child_pages_tree]` | Sottopagine ad albero a schede: immagine, titolo, riassunto e inizio del testo diviso in paragrafi, con i colori del tema |
| Elenco delle categorie | `[staipa_categories]` | Categorie e sottocategorie con il numero di articoli |
| Articoli di una categoria | `[staipa_category categories="12,34" days="7"]` | Articoli recenti di una o più categorie |
| Siti amici | `[staipa_friend_sites]` | Siti amici (Link di WordPress) divisi per categoria |
| Lettore di feed RSS | `[staipa_rss_feed url="…"]` | Contenuto di un feed RSS con cache e varie opzioni di formato; con `filtra="…"` solo gli articoli che contengono una frase, ricordati anche quando escono dal feed; `stile="schede"` mette ogni articolo in una scheda, `togli_inizio="…"` toglie una frase iniziale (es. la firma), `togli_titolo="true"` il titolo ripetuto nel testo, `titolo="…"` e `se_vuoto=""` per una sezione che compare solo quando ci sono articoli |
| Schede video | `[staipa_video_cards source="playlist" id="…"]` | Griglia di video con miniatura salvata sul sito |
| Contenuto a tempo | `[staipa_timed_reveal at="2026-12-01 10:00"]…[/staipa_timed_reveal]` | Nasconde un testo fino a una data, con conto alla rovescia |
| Leggi anche | `[staipa_leggi_anche numero="4" titolo="Leggi anche" colore="#0b5d8f"]` | Nella barra laterale degli articoli, ultimi articoli della stessa categoria principale |
| Compatibilità contenuti Jetpack | `[staipa_related]` | Gallerie a mosaico, slideshow, articoli correlati e carosello senza Jetpack |
| Anno e indirizzo | `[current-year]` `[site_url]` | Anno in corso (secondo il fuso del sito) e dominio del sito |
| Parametri dei feed | `/feed/?rand` `/feed/?count=5` | Ordine casuale e numero di articoli (1-500) nei feed del sito |
| Feed in testo semplice | `/feed/?html` | Feed senza HTML; con `?html` in HTML con i paragrafi |
| Hashtag per FS Poster | `{hashtags}` | Per FS Poster: hashtag da categorie e tag con le iniziali maiuscole (#PensieroCritico), senza spazi né doppioni |
| Caroselli per FS Poster | Instagram, TikTok | Per FS Poster: su TikTok tutte le immagini allegate invece della sola immagine in evidenza; caroselli di Instagram e TikTok senza la copertina in testa. Impostazioni in *Staipa → Caroselli FS Poster* |
| Icona Substack | blocco Icone social | Substack tra le icone social, con il suo logo invece dell'icona generica (WordPress 6.9+) |
| Ritocchi a Feedzy | `order=rand` | Per Feedzy RSS Feeds: riassunto completo, un elemento a caso, descrizione senza HTML |

La guida completa di ogni modulo, con tutti gli attributi, è in *Staipa → Contenuti*.

## Provenienza

Riunisce i plugin separati *Staipa Child Pages Tree*, *Staipa Categories Shortcode*, *Staipa Custom Category Block*, *Staipa Friend Sites Shortcode*, *Staipa RSS Feed Reader*, *Staipa Video Cards (Local) — Classic*, *Staipa Timed Reveal* e *Staipa Dopo Jetpack*. Il modulo Leggi anche era invece uno snippet WPCode di staipa.it; Anno e indirizzo, Parametri dei feed, Feed in testo semplice e Ritocchi a Feedzy erano codice scritto in `wp-config.php`. Ogni modulo contiene il codice del plugin originale, con gli stessi shortcode e le stesse impostazioni. Finché il vecchio plugin è attivo il modulo resta fermo; dopo aver acceso il modulo, il vecchio plugin non si può riattivare (darebbe errore di funzioni duplicate, e WordPress blocca l'attivazione).

## Interruttore di emergenza

In `wp-config.php`:

```php
define( 'STAIPA_SPEGNI', 'contenuti' );               // spegne tutto il plugin
define( 'STAIPA_SPEGNI', 'contenuti/schede-video' );  // spegne un solo modulo
```

Più voci separate da virgola; `tutti` spegne tutti i plugin Staipa.

## Menù Staipa

Le impostazioni sono nella voce **Staipa** della barra laterale dell'amministrazione, condivisa da tutti i plugin Staipa e aperta su Staipa Git Updater. Il menù è nel file `staipa-menu.php`, uguale in ogni plugin: vale la prima copia caricata. I vecchi indirizzi (Impostazioni → …, Strumenti → …) portano alla pagina nuova.

## Aggiornamenti

Si aggiorna da GitHub con [Staipa Git Updater](https://github.com/staipa/staipa-git-updater) quando cambia il numero di `Version` nell'intestazione.

## Licenza

GPLv2 o successiva.
