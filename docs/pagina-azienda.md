# Pagina azienda e modelli professionali

I 16 modelli approvati sono definiti in `config/company-templates.php`. Nessun sito cambia da solo: il modello lo assegna soltanto l'amministratore, in quest'ordine:

1. scelta esplicita sull'azienda (Amministrazione → Aziende → Modifica → Modello);
2. scelta esplicita sulla categoria o su una categoria superiore (Amministrazione → Categorie);
3. senza nessuna scelta resta il modello Essenziale, cioè la scheda di sempre.

Modello e colore principale sono modificabili solo dall'amministratore. Il titolare dell'azienda, da Area azienda → Pagina azienda, cambia titolo, introduzione, descrizione, sezioni, immagini e orari, e vede l'anteprima con il modello assegnato. Le sottocategorie ereditano il modello della categoria superiore, salvo una scelta esplicita.

## Aggiornamento

Distribuire codice, viste, JavaScript e CSS insieme ed eseguire le migrazioni prima di aprire il nuovo editor:

```sh
php artisan migrate --force
php artisan view:clear
```

Senza terminale (cPanel): eseguire una sola volta in phpMyAdmin `Claude outputs/pagina-azienda-colonne-contenuto.sql`, che aggiunge le colonne e registra la migrazione, poi svuotare la cache delle viste.

La migrazione `2026_12_03_180000_add_company_page_content` aggiunge esclusivamente `site_headline`, `site_intro` e `site_sections`. Non modifica descrizioni, recapiti, immagini o impostazioni esistenti. Non richiede pacchetti Composer o npm aggiuntivi.

## Modifica e anteprima

Amministrazione → Aziende → Modifica e Area azienda → Pagina azienda condividono i campi dei contenuti; il modello e il colore sono solo nella schermata dell'amministratore. L’editor permette titoli, introduzione breve, descrizione formattata e fino a 12 sezioni con titolo e testo; le sezioni si possono aggiungere, rimuovere e riordinare. Ogni sezione usa, quando disponibile e consentita dal piano, la foto nella stessa posizione della galleria. Le sezioni non compilate restano fuori dalla pagina.

Jodit è già distribuito in `public/vendor/jodit`. La formattazione supportata corrisponde al filtro HTML del server: titoli, elenchi, tabelle, citazioni e collegamenti. Script, stili arbitrari e immagini inserite nel testo vengono rimossi. Le fotografie si gestiscono separatamente.

“Anteprima delle modifiche” invia i soli valori del modulo a una rotta autenticata e restituisce la pagina senza salvare il modello. Il contesto si può scegliere tra dominio azienda e KSM. Le nuove immagini compaiono dopo il salvataggio. L’anteprima non è indicizzabile e i moduli sono disabilitati; il contenitore non consente l’invio di form. “Salva le modifiche” aggiorna la pagina pubblica, come il salvataggio precedente.

Sul dominio proprio la testata è quella dell’azienda. Dentro KSM e sui domini di rete resta la cornice del sito corrente. Logo e colori dell’azienda sono confinati alla sua pagina. Le sezioni seguono le funzionalità concesse dal piano; non vengono mostrati cataloghi, contatti, orari (funzione della vetrina), immagini o recensioni non consentiti. Le aziende che vendono hanno il carrello nella testata della propria pagina.

## Verifica

`ProfessionalCompanyPageTest` verifica il rendering dei modelli, gli indirizzi interni, l’ereditarietà delle categorie, i permessi, la pulizia HTML, il salvataggio e l’anteprima senza scritture. I test usano il database in memoria, senza chiamate a servizi esterni.
