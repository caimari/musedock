<?php
// Modelli legali UE in italiano (tradotti dalla versione spagnola)
return [
            'cookie-policy' => [
                'title' => 'Cookie Policy',
                'content' => <<<'HTML'
<h2>1. Responsabile dell'uso dei cookie</h2>
<p>Il responsabile dell'uso dei cookie su questo sito web è <strong>{{legal_name}}</strong>, titolare di <strong>{{site_name}}</strong>. Per maggiori informazioni, consulta le nostre <a href="/aviso-legal">Note legali</a> e la nostra <a href="/privacy">Informativa sulla privacy</a>.</p>

<h2>2. Cosa sono i cookie?</h2>
<p>I cookie sono piccoli file di testo che i siti web memorizzano sul tuo dispositivo (computer, tablet o smartphone) quando li visiti. Consentono al sito web di ricordare le tue azioni e preferenze per un determinato periodo di tempo.</p>

<h2>3. Base giuridica per l'uso dei cookie</h2>
<p>I cookie tecnicamente necessari vengono installati sulla base del legittimo interesse del titolare o della necessità di fornire il servizio richiesto dall'utente (art. 6.1.f GDPR). Non richiedono il consenso preventivo.</p>
<!-- analytics-cookies-start -->
<p>I cookie analitici e di terze parti richiedono il consenso preventivo e informato dell'utente (art. 6.1.a GDPR, art. 22.2 LSSI-CE, la legge spagnola sui servizi della società dell'informazione). Tale consenso viene raccolto tramite il banner dei cookie mostrato alla prima visita del sito web.</p>
<!-- analytics-cookies-end -->

<h2>4. Cookie che utilizziamo</h2>

<h3>Cookie tecnici (strettamente necessari)</h3>
<p>Questi cookie sono essenziali per il funzionamento del sito web. Non richiedono il consenso e non possono essere disattivati.</p>
<table>
<thead>
<tr><th>Cookie</th><th>Titolare</th><th>Finalità</th><th>Durata</th></tr>
</thead>
<tbody>
<tr><td><code>PHPSESSID</code></td><td>Prima parte</td><td>Identificativo di sessione del server. Necessario per mantenere la sessione dell'utente.</td><td>Sessione</td></tr>
<tr><td><code>musedock_lang</code></td><td>Prima parte</td><td>Memorizza la preferenza di lingua selezionata dall'utente.</td><td>1 anno</td></tr>
<tr><td><code>musedock_cookies_accepted</code></td><td>Prima parte</td><td>Registra se l'utente ha interagito con l'avviso sui cookie.</td><td>1 anno</td></tr>
<tr><td><code>musedock_cookie_analytics</code></td><td>Prima parte</td><td>Memorizza la preferenza dell'utente relativa ai cookie analitici.</td><td>1 anno</td></tr>
</tbody>
</table>

<!-- analytics-cookies-start -->
<h3>Cookie analitici (richiedono il consenso)</h3>
<p>Questi cookie consentono di riconoscere e contare il numero di visitatori e di analizzare come navigano nel sito web. Vengono installati solo se l'utente li accetta espressamente tramite il banner del consenso.</p>
<table>
<thead>
<tr><th>Cookie</th><th>Titolare</th><th>Finalità</th><th>Durata</th></tr>
</thead>
<tbody>
<tr><td><code>_ga</code></td><td>Google (terza parte)</td><td>Distingue gli utenti unici mediante un identificativo casuale.</td><td>2 anni</td></tr>
<tr><td><code>_ga_*</code></td><td>Google (terza parte)</td><td>Memorizza lo stato della sessione in Google Analytics.</td><td>2 anni</td></tr>
<tr><td><code>_gid</code></td><td>Google (terza parte)</td><td>Distingue gli utenti e limita la frequenza delle richieste.</td><td>24 ore</td></tr>
</tbody>
</table>
<p>I cookie di Google Analytics possono comportare trasferimenti internazionali di dati verso server di Google LLC (USA), tutelati dalle clausole contrattuali tipo della Commissione europea. Per maggiori informazioni: <a href="https://policies.google.com/privacy" target="_blank" rel="noopener">Informativa sulla privacy di Google</a>.</p>
<!-- analytics-cookies-end -->

<!-- no-analytics-notice-start -->
<h3>Cookie analitici</h3>
<p>Attualmente questo sito web <strong>non utilizza cookie analitici né di terze parti</strong>. Le statistiche di utilizzo vengono ottenute analizzando i log del server, senza installare cookie aggiuntivi nel browser dell'utente.</p>
<p>Qualora in futuro vengano attivati cookie analitici o di prestazione, l'utente ne sarà informato e gli verrà chiesto il consenso preventivo prima della loro installazione. La presente policy sarà aggiornata di conseguenza.</p>
<!-- no-analytics-notice-end -->

<!-- advertising-cookies-start -->
<h3>Cookie pubblicitari (richiedono il consenso)</h3>
<p>Questo sito web utilizza servizi pubblicitari di terze parti che possono installare cookie sul tuo dispositivo per mostrare annunci pertinenti in base ai tuoi interessi e alle tue visite precedenti a questo e ad altri siti web. Vengono installati solo se accetti i cookie non essenziali tramite il banner del consenso.</p>
<table>
<thead>
<tr><th>Cookie</th><th>Titolare</th><th>Finalità</th><th>Durata</th></tr>
</thead>
<tbody>
<tr><td><code>__gads</code></td><td>Google (terza parte)</td><td>Misura le interazioni con gli annunci del sito web ed evita che gli stessi annunci vengano mostrati ripetutamente.</td><td>13 mesi</td></tr>
<tr><td><code>__gpi</code></td><td>Google (terza parte)</td><td>Memorizza informazioni per mostrare annunci personalizzati.</td><td>13 mesi</td></tr>
<tr><td><code>IDE</code></td><td>Google DoubleClick (terza parte)</td><td>Utilizzato per mostrare annunci personalizzati e misurare l'efficacia delle campagne pubblicitarie.</td><td>13 mesi</td></tr>
<tr><td><code>test_cookie</code></td><td>Google DoubleClick (terza parte)</td><td>Verifica se il browser dell'utente supporta i cookie.</td><td>15 minuti</td></tr>
</tbody>
</table>
<p>I cookie pubblicitari di Google possono comportare trasferimenti internazionali di dati verso server di Google LLC (USA), tutelati dalle clausole contrattuali tipo della Commissione europea. Per maggiori informazioni: <a href="https://policies.google.com/technologies/ads" target="_blank" rel="noopener">Come Google utilizza i cookie nella pubblicità</a>.</p>
<p>Puoi scegliere di non ricevere pubblicità personalizzata visitando le <a href="https://adssettings.google.com/" target="_blank" rel="noopener">Impostazioni annunci di Google</a> o il sito <a href="https://optout.aboutads.info/" target="_blank" rel="noopener">Your Online Choices</a>.</p>
<!-- advertising-cookies-end -->

<h2>5. Come gestire i cookie?</h2>
<p>Puoi gestire le tue preferenze sui cookie in qualsiasi momento:</p>
<ul>
<li><strong>Da questo sito web:</strong> fai clic su "Impostazioni cookie" nel piè di pagina per rivedere e modificare le tue preferenze.</li>
<li><strong>Dal tuo browser:</strong> puoi configurarlo per rifiutare i cookie, eliminare quelli esistenti o ricevere un avviso prima che vengano installati.</li>
</ul>
<!-- analytics-cookies-start -->
<p>Puoi revocare il consenso ai cookie non essenziali in qualsiasi momento con la stessa facilità con cui lo hai prestato. La revoca del consenso non pregiudica la liceità del trattamento effettuato prima della revoca.</p>
<!-- analytics-cookies-end -->
<p>Tieni presente che l'eliminazione dei cookie tecnici può compromettere il corretto funzionamento del sito web.</p>

<h2>6. Contatti</h2>
<p>Per qualsiasi domanda su questa cookie policy:</p>
<ul>
<li>E-mail: <a href="mailto:{{legal_email}}">{{legal_email}}</a></li>
</ul>

<p><em>Ultimo aggiornamento: {{last_updated}}</em></p>
HTML
            ],

            'terms-and-conditions' => [
                'title' => 'Termini e condizioni d\'uso',
                'content' => <<<'HTML'
<style>.legal-autonumber{counter-reset:legal-section}.legal-autonumber>h2::before{counter-increment:legal-section;content:counter(legal-section) ". "}</style>
<div class="legal-autonumber">
<p>I presenti Termini e condizioni disciplinano l'accesso e l'uso del sito web <strong>{{site_name}}</strong>, di titolarità di <strong>{{legal_name}}</strong>. Accedendo e utilizzando questo sito web, l'utente accetta di essere vincolato da questi termini. Se non sei d'accordo, ti preghiamo di non utilizzare il sito.</p>
<p>Per informazioni sul trattamento dei dati personali, consulta la nostra <a href="/privacy">Informativa sulla privacy</a>. Per i dati identificativi del titolare, consulta le <a href="/aviso-legal">Note legali</a>.</p>

<h2>Uso del sito web</h2>
<p>L'utente si impegna a utilizzare il sito web in conformità alla legge, ai presenti Termini e condizioni e alle buone pratiche generalmente accettate su Internet. È vietato:</p>
<ul>
<li>Utilizzare il sito web per scopi illeciti o contrari all'ordine pubblico.</li>
<li>Tentare di accedere ad aree riservate del sito web senza autorizzazione.</li>
<li>Introdurre virus, malware o qualsiasi codice dannoso.</li>
<li>Svolgere attività che possano danneggiare, sovraccaricare o impedire il normale funzionamento del sito web.</li>
<li>Pubblicare commenti con contenuti illeciti, diffamatori, offensivi, spam o che violino i diritti di terzi.</li>
</ul>

<h2>Proprietà intellettuale e industriale</h2>
<p>I diritti di proprietà intellettuale e industriale sui contenuti di questo sito web spettano a <strong>{{legal_name}}</strong> o ai rispettivi legittimi titolari, come indicato nelle <a href="/aviso-legal">Note legali</a>. Ne sono vietate la riproduzione, la distribuzione o la trasformazione senza autorizzazione espressa.</p>

<!-- registration-start -->
<h2>Registrazione degli utenti e account</h2>

<h3>Creazione dell'account</h3>
<p>Per accedere a determinate funzionalità del sito web, può essere necessario creare un account utente. L'utente si impegna a:</p>
<ul>
<li>Fornire informazioni veritiere, aggiornate e complete durante la registrazione.</li>
<li>Mantenere riservate le proprie credenziali di accesso.</li>
<li>Segnalare immediatamente qualsiasi uso non autorizzato del proprio account.</li>
</ul>

<h3>Uso accettabile</h3>
<p>L'utente è responsabile di tutte le attività svolte dal proprio account. È vietato:</p>
<ul>
<li>Creare account con dati falsi o sostituendosi all'identità di terzi.</li>
<li>Condividere le credenziali di accesso con terzi.</li>
<li>Utilizzare l'account per inviare contenuti illegali, offensivi o che violino i diritti di terzi.</li>
</ul>

<h3>Sospensione e chiusura</h3>
<p><strong>{{legal_name}}</strong> si riserva il diritto di sospendere o chiudere gli account utente che violino questi termini, previa notifica salvo in casi di urgenza o di violazione grave. L'utente può richiedere la chiusura del proprio account in qualsiasi momento contattandoci.</p>
<!-- registration-end -->

<!-- paid-services-start -->
<h2>Condizioni di acquisto</h2>

<h3>Prezzi e fatturazione</h3>
<p>I prezzi dei servizi o prodotti offerti sono indicati sul sito web e includono le imposte applicabili, salvo diversa indicazione. <strong>{{legal_name}}</strong> si riserva il diritto di modificare i prezzi in qualsiasi momento, senza che ciò incida sugli ordini già confermati.</p>

<h3>Procedura di acquisto</h3>
<p>Il contratto per i servizi si perfeziona con l'accettazione dell'ordine da parte dell'utente e la conferma del pagamento. Una ricevuta d'acquisto sarà inviata all'indirizzo e-mail fornito.</p>

<h3>Politica di rimborso</h3>
<p>I rimborsi saranno gestiti in conformità alla normativa applicabile. Nel caso di servizi digitali, l'utente accetta che, una volta iniziata la prestazione del servizio con il suo consenso espresso, può perdere il diritto di recesso.</p>

<h3>Diritto di recesso</h3>
<p>Ai sensi della normativa europea a tutela dei consumatori, l'utente che riveste la qualità di consumatore dispone di un termine di 14 giorni di calendario dalla conclusione del contratto per esercitare il proprio diritto di recesso, senza dover fornire alcuna motivazione. In particolare, ai sensi dell'articolo 103.m) del Real Decreto Legislativo 1/2007 (testo unico spagnolo a tutela dei consumatori), il diritto di recesso non si applica alla fornitura di contenuto digitale non su supporto materiale quando l'esecuzione è iniziata con il previo consenso espresso del consumatore e con la sua accettazione del fatto che in tal modo perde il diritto di recesso. Per esercitare tale diritto nei casi in cui sia applicabile, contattaci all'indirizzo <a href="mailto:{{legal_email}}">{{legal_email}}</a>.</p>
<!-- paid-services-end -->

<h2>Link a siti di terzi</h2>
<p>Questo sito web può contenere link a siti di terzi. <strong>{{legal_name}}</strong> non controlla tali siti né è responsabile dei loro contenuti o delle loro informative sulla privacy. Per maggiori dettagli, consulta le <a href="/aviso-legal">Note legali</a>.</p>

<h2>Limitazione di responsabilità</h2>
<p><strong>{{legal_name}}</strong> non garantisce la disponibilità ininterrotta del sito web né l'assenza di errori nei suoi contenuti. L'uso delle informazioni e dei materiali pubblicati è di esclusiva responsabilità dell'utente. In nessun caso <strong>{{legal_name}}</strong> sarà responsabile di danni indiretti, incidentali o consequenziali derivanti dall'uso del sito web.</p>

<h2>Modifiche</h2>
<p>Ci riserviamo il diritto di modificare i presenti Termini e condizioni in qualsiasi momento. Le modifiche entreranno in vigore dalla loro pubblicazione sul sito web. L'uso continuato del sito dopo la pubblicazione delle modifiche implica l'accettazione dei nuovi termini.</p>

<h2>Legge applicabile e foro competente</h2>
<p>I presenti Termini e condizioni sono regolati dalla legge spagnola. Per la risoluzione di qualsiasi controversia, le parti si sottopongono ai giudici e ai tribunali competenti secondo la legge, fatto salvo quanto previsto dalla normativa applicabile in materia di consumatori e utenti.</p>

<h2>Contatti</h2>
<p>Per qualsiasi domanda relativa a questi termini:</p>
<ul>
<li>E-mail: <a href="mailto:{{legal_email}}">{{legal_email}}</a></li>
</ul>
</div>

<p><em>Ultimo aggiornamento: {{last_updated}}</em></p>
HTML
            ],

            'aviso-legal' => [
                'title' => 'Note legali',
                'content' => <<<'HTML'
<h2>1. Dati identificativi</h2>
<p>In adempimento dell'articolo 10 della Ley 34/2002, dell'11 luglio, sui servizi della società dell'informazione e sul commercio elettronico (LSSI-CE), si informano gli utenti dei dati del titolare di questo sito web:</p>
<ul>
<li><strong>Denominazione:</strong> {{legal_name}}</li>
<li><strong>NIF/CIF:</strong> {{legal_nif}}</li>
<li><strong>Indirizzo:</strong> {{legal_address}}</li>
<li><strong>E-mail:</strong> <a href="mailto:{{legal_email}}">{{legal_email}}</a></li>
<li><strong>Iscritta al:</strong> {{legal_registry_data}}</li>
</ul>

<h2>2. Oggetto e ambito di applicazione</h2>
<p>Le presenti Note legali disciplinano l'accesso e l'uso del sito web <strong>{{site_name}}</strong>. L'accesso al sito web comporta l'accettazione piena e senza riserve delle presenti condizioni.</p>

<h2>3. Proprietà intellettuale e industriale</h2>
<p>Tutti i contenuti del sito web (testi, immagini, design, codice sorgente, loghi, marchi, ecc.) sono di proprietà di <strong>{{legal_name}}</strong> o dei rispettivi legittimi titolari e sono tutelati dalla normativa vigente in materia di proprietà intellettuale e industriale.</p>
<p>Sono vietate la riproduzione, la distribuzione, la comunicazione al pubblico o la trasformazione di tali contenuti senza l'autorizzazione espressa del titolare.</p>

<h2>4. Responsabilità</h2>
<p><strong>{{legal_name}}</strong>, titolare di <strong>{{site_name}}</strong>, non è responsabile dei danni e pregiudizi che possano derivare dall'uso dei contenuti del sito web, né dalla mancata disponibilità o continuità del servizio. L'utente è l'unico responsabile dell'uso che fa del sito web.</p>

<h2>5. Politica sui link</h2>
<p>Il sito web può contenere link a siti web di terzi. <strong>{{legal_name}}</strong> non controlla tali siti e non è responsabile dei loro contenuti. L'inserimento di un link non implica approvazione né raccomandazione del sito collegato.</p>

<h2>6. Legge applicabile e foro competente</h2>
<p>Le presenti condizioni sono regolate dalla legge spagnola vigente. Per la risoluzione di qualsiasi controversia derivante dall'accesso o dall'uso di questo sito web, le parti si sottopongono ai giudici e ai tribunali competenti secondo la legge, fatto salvo quanto previsto dalla normativa applicabile in materia di consumatori e utenti.</p>

<h2>7. Contatti</h2>
<p>Per qualsiasi domanda relativa alle presenti Note legali, puoi contattarci all'indirizzo:</p>
<ul>
<li>E-mail: <a href="mailto:{{legal_email}}">{{legal_email}}</a></li>
</ul>

<p><em>Ultimo aggiornamento: {{last_updated}}</em></p>
HTML
            ],

            'privacy' => [
                'title' => 'Informativa sulla privacy',
                'content' => <<<'HTML'
<p>La presente Informativa sulla privacy ha lo scopo di informare l'utente sul trattamento dei suoi dati personali effettuato tramite il sito web <strong>{{site_name}}</strong>.</p>

<h2>1. Titolare del trattamento</h2>
<ul>
<li><strong>Titolare:</strong> {{legal_name}}</li>
<li><strong>NIF/CIF:</strong> {{legal_nif}}</li>
<li><strong>Indirizzo:</strong> {{legal_address}}</li>
<li><strong>E-mail:</strong> <a href="mailto:{{legal_email}}">{{legal_email}}</a></li>
<li><strong>Iscritta al:</strong> {{legal_registry_data}}</li>
</ul>
<p>Per maggiori informazioni sul titolare, consulta le nostre <a href="/aviso-legal">Note legali</a>.</p>

<h2>2. Dati che raccogliamo</h2>

<h3>Dati forniti dall'utente</h3>
<p>Possiamo raccogliere i dati personali che ci fornisci direttamente tramite moduli di contatto, iscrizioni o registrazioni:</p>
<ul>
<li>Nome e cognome</li>
<li>Indirizzo e-mail</li>
<li>Numero di telefono (se fornito)</li>
<li>Dati dei commenti sul blog (nome, e-mail, sito web facoltativo, contenuto del commento e, in modo automatico, l'indirizzo IP e il browser da cui viene inviato)</li>
<li>Qualsiasi altra informazione che decidi di fornirci volontariamente</li>
</ul>
<p>L'e-mail di un commento viene utilizzata esclusivamente per moderarlo e prevenire lo spam (ad esempio, per riconoscere chi ha già commenti approvati). Non viene mostrata pubblicamente né utilizzata per inviarti comunicazioni, salvo che tu ti iscriva separatamente tramite l'apposito modulo e prestando il relativo consenso.</p>

<h3>Dati raccolti automaticamente</h3>
<p>Durante la navigazione su questo sito web, possiamo raccogliere automaticamente alcune informazioni tecniche:</p>
<ul>
<li>Indirizzo IP (anonimizzato ove possibile)</li>
<li>Tipo di browser e sistema operativo</li>
<li>Pagine visitate, tempo di permanenza e modalità di navigazione</li>
<li>Dati dei cookie (consulta la nostra <a href="/cookie-policy">Cookie Policy</a>)</li>
</ul>
<p>Il nostro server registra i dati di accesso (indirizzo IP, data/ora, pagine richieste, user agent) per finalità di sicurezza e di analisi statistica interna, senza installare cookie aggiuntivi nel browser dell'utente.</p>

<h2>3. Finalità e basi giuridiche del trattamento</h2>
<p>Trattiamo i tuoi dati personali per le seguenti finalità, sulla base delle basi giuridiche indicate ai sensi dell'articolo 6 del GDPR:</p>
<table>
<thead>
<tr><th>Finalità</th><th>Base giuridica</th></tr>
</thead>
<tbody>
<tr><td>Rispondere a domande e richieste di contatto</td><td>Consenso dell'interessato (art. 6.1.a)</td></tr>
<tr><td>Gestione della newsletter, se ti iscrivi: notizie, bandi, offerte e inviti di festival, eventi, piattaforme e servizi partner (le inviamo noi; non cediamo mai la tua e-mail ai partner)</td><td>Consenso dell'interessato (art. 6.1.a)</td></tr>
<tr><td>Gestione e moderazione dei commenti sul blog</td><td>Consenso dell'interessato (art. 6.1.a) e legittimo interesse a prevenire spam e abusi (art. 6.1.f)</td></tr>
<tr><td>Analisi dell'uso del sito web e miglioramento del servizio</td><td>Legittimo interesse del titolare (art. 6.1.f)</td></tr>
<tr><td>Adempimento di obblighi fiscali e di legge</td><td>Obbligo legale (art. 6.1.c)</td></tr>
<tr><td>Prevenzione delle frodi e sicurezza del sito web</td><td>Legittimo interesse del titolare (art. 6.1.f)</td></tr>
</tbody>
</table>

<h2>4. Periodo di conservazione dei dati</h2>
<p>I dati personali saranno conservati per il tempo necessario a conseguire la finalità per cui sono stati raccolti e, successivamente, per i termini di prescrizione previsti dalla legge applicabile:</p>
<ul>
<li><strong>Dati di contatto:</strong> finché dura il rapporto con l'utente o fino a quando questi ne richieda la cancellazione.</li>
<li><strong>Dati dei commenti:</strong> finché il commento resta pubblicato o fino alla richiesta di cancellazione, salvo obblighi legali di conservazione. I commenti, sia pubblicati sia in attesa, e i dati associati (e-mail, indirizzo IP e browser) non vengono eliminati salvo che la persona che li ha scritti lo richieda espressamente (puoi chiederlo in qualsiasi momento scrivendo al contatto indicato nella presente informativa). Ci riserviamo il diritto di rimuovere i commenti che violano le regole del sito, come lo spam o i contenuti illeciti od offensivi.</li>
<li><strong>Dati di navigazione:</strong> in base alla durata dei cookie utilizzati (consulta la Cookie Policy).</li>
<li><strong>Dati fiscali:</strong> per i termini previsti dalla normativa tributaria applicabile.</li>
</ul>

<h2>5. Destinatari e categorie di responsabili del trattamento</h2>
<p>Non vendiamo né affittiamo i tuoi dati personali. Possiamo condividere i tuoi dati con le seguenti categorie di destinatari, nella misura necessaria alle finalità indicate:</p>
<ul>
<li><strong>Fornitori di hosting web:</strong> per l'archiviazione e l'erogazione del sito web.</li>
<li><strong>Fornitori di servizi di posta elettronica:</strong> per l'invio di comunicazioni.</li>
<li><strong>Strumenti di analisi web:</strong> per l'analisi statistica dell'uso del sito (dati anonimizzati ove possibile).</li>
<!-- advertising-privacy-start -->
<li><strong>Reti pubblicitarie (Google AdSense/DoubleClick):</strong> per la gestione e la personalizzazione degli annunci mostrati sul sito web. Google può raccogliere dati di navigazione tramite cookie per offrire pubblicità basata sugli interessi. Consulta l'<a href="https://policies.google.com/privacy" target="_blank" rel="noopener">Informativa sulla privacy di Google</a>.</li>
<!-- advertising-privacy-end -->
<li><strong>Autorità pubbliche:</strong> quando sussista un obbligo di legge.</li>
</ul>

<h2>6. Trasferimenti internazionali di dati</h2>
<p>Alcuni dei fornitori menzionati possono avere sede al di fuori dello Spazio economico europeo (SEE). In tali casi, ci assicuriamo che detti trasferimenti avvengano con garanzie adeguate, come le clausole contrattuali tipo approvate dalla Commissione europea o le decisioni di adeguatezza.</p>

<h2>7. Sicurezza dei dati</h2>
<p>Adottiamo misure di sicurezza tecniche e organizzative adeguate per proteggere i tuoi dati personali da accessi non autorizzati, alterazione, divulgazione o distruzione accidentale o illecita. Tuttavia, nessun sistema è completamente sicuro e non possiamo garantire la sicurezza assoluta dei dati.</p>

<h2>8. I tuoi diritti</h2>
<p>Ai sensi del GDPR e della normativa applicabile, hai diritto di:</p>
<ul>
<li><strong>Accesso:</strong> ottenere conferma che sia o meno in corso un trattamento dei tuoi dati e accedervi.</li>
<li><strong>Rettifica:</strong> chiedere la correzione di dati inesatti o incompleti.</li>
<li><strong>Cancellazione:</strong> chiedere la cancellazione dei tuoi dati (diritto all'oblio) quando non sono più necessari.</li>
<li><strong>Limitazione:</strong> chiedere la limitazione del trattamento in determinate circostanze.</li>
<li><strong>Opposizione:</strong> opporti al trattamento basato sul legittimo interesse.</li>
<li><strong>Portabilità:</strong> ricevere i tuoi dati in un formato strutturato e di uso comune.</li>
<li><strong>Revoca del consenso:</strong> quando il trattamento si basa sul tuo consenso, puoi revocarlo in qualsiasi momento senza pregiudicare la liceità del trattamento effettuato in precedenza.</li>
<li><strong>Reclamo:</strong> proporre reclamo all'autorità di controllo competente: {{supervisory_authority}}.</li>
</ul>
<p>Per esercitare uno qualsiasi di questi diritti, contattaci all'indirizzo <a href="mailto:{{legal_email}}">{{legal_email}}</a>, indicando il diritto che desideri esercitare. Solo in caso di dubbi ragionevoli sulla tua identità ti chiederemo qualche dato aggiuntivo per confermarla.</p>

<h2>9. Modifiche alla presente informativa</h2>
<p>Ci riserviamo il diritto di modificare la presente Informativa sulla privacy in qualsiasi momento. Le modifiche entreranno in vigore dalla loro pubblicazione su questo sito web. Ti consigliamo di consultare periodicamente questa pagina.</p>

<p><em>Ultimo aggiornamento: {{last_updated}}</em></p>
HTML
            ],
        ];
