<?php
// Testi legali US in italiano, tradotti da SharedUsLegalPagesService (inglese).
// Stesse sezioni, marcatori <!-- … --> e {{placeholders}}. Chiave = profilo; un profilo assente viene mostrato in inglese.
return ['editorial' => [
    'aviso-legal' => ['title' => 'Note legali', 'content' => <<<'HTML'
<h2>1. Gestore del sito</h2>
<p><strong>{{site_name}}</strong> è gestito da:</p>
<ul>
<li><strong>Denominazione legale:</strong> {{legal_name}}</li>
<li><strong>Giurisdizione della società:</strong> {{us_state}}, Stati Uniti</li>
<li><strong>Registrazione statale:</strong> {{legal_registry_data}}</li>
<li><strong>Indirizzo:</strong> {{legal_address}}</li>
<li><strong>Contatto:</strong> <a href="mailto:{{legal_email}}">{{legal_email}}</a></li>
</ul>
<h2>2. Informazioni su questo sito</h2>
<p>Questo sito pubblica contenuti editoriali. Le opinioni firmate appartengono ai rispettivi autori. La pubblicità e i contenuti sponsorizzati devono essere chiaramente identificati.</p>
<h2>3. Proprietà intellettuale</h2>
<p>I testi, le immagini, i film, la musica, i loghi e il design del sito appartengono a {{legal_name}} o ai rispettivi titolari dei diritti. L’accesso al sito non trasferisce alcun diritto di proprietà e non autorizza la riproduzione o la distribuzione di materiale protetto, salvo quanto consentito dalla legge o dal titolare dei diritti.</p>
<h2>4. Informazioni del sito e link a terzi</h2>
<p>Ci impegniamo a mantenere le informazioni accurate e aggiornate. La disponibilità e i contenuti possono cambiare. I siti collegati sono gestiti dai rispettivi fornitori e hanno condizioni e pratiche sulla privacy proprie.</p>
<h2>5. Legge applicabile</h2>
<p>Le presenti note sono disciplinate dalle leggi applicabili di {{us_state}} e dal diritto federale degli Stati Uniti. Ciò non esclude i diritti inderogabili dei consumatori o in materia di protezione dei dati che ti spettano.</p>
<h2>6. Contatto</h2>
<p>Per domande sul gestore o sulle presenti note, scrivi a <a href="mailto:{{legal_email}}">{{legal_email}}</a>. Le informazioni sui dati personali si trovano nella nostra <a href="/privacy">Informativa sulla privacy</a>.</p>
<p><em>Ultimo aggiornamento: {{last_updated}}</em></p>
HTML],
    'terms-and-conditions' => ['title' => 'Termini e condizioni', 'content' => <<<'HTML'
<h2>1. Oggetto</h2>
<p>I presenti termini disciplinano l’uso di <strong>{{site_name}}</strong>, gestito da {{legal_name}}{{legal_address_parenthetical}}. Questo sito pubblica contenuti editoriali. Le opinioni firmate appartengono ai rispettivi autori. La pubblicità e i contenuti sponsorizzati devono essere chiaramente identificati.</p>
<h2>2. Uso responsabile</h2>
<p>Non utilizzare il sito per scopi illeciti, non violare i diritti altrui, non trasmettere informazioni fuorvianti, non tentare accessi non autorizzati e non interferire con il servizio. I link e le citazioni brevi devono rispettare le norme applicabili sul diritto d’autore.</p>
<h2>3. Contenuti e proposte</h2>
<p>L’invio di una proposta o di materiale non ne garantisce la pubblicazione e non trasferisce i diritti d’autore. Qualsiasi autorizzazione alla pubblicazione deve seguire le condizioni editoriali concordate. Devi disporre dei diritti necessari sul materiale che invii.</p>
<!-- registration-start -->
<h2>Account</h2>
<p>Quando è possibile creare un account, fornisci informazioni accurate e proteggi le tue credenziali. La procedura di registrazione indica la piattaforma utilizzata per gli account e le condizioni applicabili. Possiamo limitare gli usi impropri in conformità a tali condizioni e alla legge applicabile.</p>
<!-- registration-end -->
<!-- paid-services-start -->
<h2>Acquisti e iscrizioni a pagamento</h2>
<p>Il prezzo, la valuta, il contenuto del servizio e le condizioni di annullamento o rimborso applicabili devono essere disponibili prima del pagamento. Le condizioni specifiche accettate per l’acquisto o l’iscrizione disciplinano tale operazione. I presenti termini generali del sito non modificano le tariffe pubblicate, i regolamenti di partecipazione o i contratti esistenti.</p>
<!-- paid-services-end -->
<h2>4. Dati personali e cookie</h2>
<p>Consulta la nostra <a href="/privacy">Informativa sulla privacy</a> e la nostra <a href="/cookie-policy">Cookie policy</a> per maggiori informazioni sul trattamento dei dati e sulle tue scelte.</p>
<h2>5. Disponibilità e responsabilità</h2>
<p>Possiamo effettuare la manutenzione del sito, aggiornarlo o interromperlo temporaneamente. Nessuna disposizione dei presenti termini esclude una responsabilità che non può essere legalmente esclusa né limita i tuoi diritti inderogabili di consumatore. Gli impegni relativi a uno specifico servizio restano disciplinati dal contratto applicabile.</p>
<h2>6. Legge applicabile</h2>
<p>I presenti termini del sito sono disciplinati dalle leggi applicabili di {{us_state}} e dal diritto federale degli Stati Uniti, senza privarti dei diritti inderogabili né dell’accesso ai tribunali previsti dalla legge applicabile.</p>
<h2>7. Modifiche e contatto</h2>
<p>Gli aggiornamenti dei presenti termini saranno pubblicati in questa pagina. Non modificano retroattivamente un’iscrizione accettata né un contratto di servizio. Domande: <a href="mailto:{{legal_email}}">{{legal_email}}</a>.</p>
<p><em>Ultimo aggiornamento: {{last_updated}}</em></p>
HTML],
    'privacy' => ['title' => 'Informativa sulla privacy', 'content' => <<<'HTML'
<p><strong>Sito:</strong> {{site_name}}. <strong>Titolare del trattamento:</strong> {{legal_name}}, {{us_state}}, Stati Uniti. <strong>Indirizzo:</strong> {{legal_address}}. <strong>Contatto per la privacy:</strong> <a href="mailto:{{legal_email}}">{{legal_email}}</a>.</p>
<h2>1. Informazioni che trattiamo</h2>
<ul>
<li><strong>Messaggi e moduli:</strong> il nome, l’indirizzo e-mail, il messaggio, gli allegati e le altre informazioni che scegli di inviarci. Se invii una proposta, utilizziamo le informazioni necessarie per esaminarla e risponderti.</li>
<li><strong>Informazioni tecniche:</strong> l’indirizzo IP, le informazioni sul browser e sul dispositivo, le pagine richieste, le date e i registri di sicurezza necessari per gestire e proteggere il sito.</li>
<li><strong>Funzioni facoltative:</strong> quando sono disponibili e utilizzate, le iscrizioni alla newsletter, i commenti o altri invii, insieme alle informazioni necessarie per gestirli e registrare le tue preferenze.</li>

<!-- registration-start -->
<li><strong>Account:</strong> le informazioni dell’account e del profilo che fornisci, l’autenticazione e l’attività del servizio necessarie per gestire il tuo accesso.</li>
<!-- registration-end -->
<!-- paid-services-start -->
<li><strong>Operazioni:</strong> l’ordine o l’iscrizione, i dati di fatturazione, l’importo, il riferimento e lo stato del pagamento necessari per fornire il servizio e conservare la documentazione obbligatoria. I pagamenti sono trattati dal fornitore indicato al momento del pagamento, secondo la propria informativa sulla privacy.</li>
<!-- paid-services-end -->
</ul>
<h2>2. Finalità e scelte</h2>
<p>Utilizziamo queste informazioni per rispondere alle richieste, fornire i servizi che richiedi, esaminare proposte o iscrizioni, gestire le iscrizioni facoltative, mantenere sicuro il sito e adempiere gli obblighi di legge applicabili. Le iscrizioni promozionali e i cookie facoltativi sono gestiti tramite le scelte che ti vengono presentate; non sono necessari per il semplice contatto.</p>
<!-- eu-start -->
<p>Quando si applica la normativa sulla protezione dei dati dell’UE o del Regno Unito, le basi giuridiche comprendono il consenso per i cookie e le iscrizioni facoltativi; le misure precontrattuali adottate su tua richiesta e l’esecuzione di un contratto; i legittimi interessi, come la sicurezza e la risposta alle richieste; e gli obblighi di legge applicabili. Puoi revocare il consenso senza pregiudicare la liceità del trattamento precedente.</p>
<!-- eu-end -->
<h2>3. Fornitori e comunicazione dei dati</h2>
<p>Le informazioni sono trattate dai fornitori necessari per il funzionamento del sito e del servizio richiesto, ad esempio per l’hosting, la sicurezza, l’e-mail e, ove applicabile, le piattaforme di iscrizione e di pagamento. Possiamo comunicare informazioni quando la legge lo richiede o quando è necessario per tutelare dei diritti. Un semplice link a un terzo non ti registra presso quel fornitore.</p>
<!-- advertising-privacy-start -->
<p>Quando viene mostrata pubblicità, fornitori pubblicitari come Google possono ricevere informazioni sulla navigazione e sul dispositivo tramite tecnologie pubblicitarie facoltative. Consulta le <a href="https://policies.google.com/technologies/ads" target="_blank" rel="noopener noreferrer">informazioni di Google sulla pubblicità</a> e le scelte disponibili in Impostazioni dei cookie.</p>
<!-- advertising-privacy-end -->
<h2>4. Luogo del trattamento e conservazione</h2>
<p>Le informazioni possono essere trattate negli Stati Uniti, nell’Unione europea e nei paesi in cui operano i nostri fornitori. I trattamenti internazionali restano soggetti ai requisiti applicabili in materia di protezione dei dati. Conserviamo le informazioni per la finalità per cui sono state raccolte e per soddisfare i requisiti applicabili in materia di contabilità, sicurezza o reclami; la durata dipende dal tipo di informazione. Puoi chiederne la cancellazione, fatti salvi i dati che la legge impone di conservare.</p>
<h2>5. I tuoi diritti e contatto</h2>
<p>Scrivi a <a href="mailto:{{legal_email}}">{{legal_email}}</a> per domande sulle tue informazioni o per chiederne l’accesso, la rettifica o la cancellazione. A seconda della legge applicabile, puoi anche avere il diritto di opporti al trattamento, chiederne la limitazione, ottenere una copia portabile o rifiutare determinati usi pubblicitari. Possiamo chiedere informazioni proporzionate per verificare la tua identità e risponderemo entro il termine di legge applicabile. Non subirai alcuno svantaggio per aver esercitato diritti tutelati.</p>
<!-- eu-start -->
<p>Quando si applica la normativa sulla protezione dei dati dell’UE o del Regno Unito, puoi anche presentare un reclamo all’autorità di protezione dei dati competente.</p>
<!-- eu-end -->
<h2>6. Cookie e segnali del browser</h2>
<p>La nostra <a href="/cookie-policy">Cookie policy</a> spiega l’archiviazione nel browser e le statistiche facoltative. Puoi rivedere o revocare le tue scelte sui cookie facoltativi in Impostazioni dei cookie. Attualmente questo sito non modifica le proprie impostazioni dei cookie in risposta al segnale Do Not Track del browser.</p>
<h2>7. Minori</h2>
<p>Il sito non è rivolto ai bambini di età inferiore a 13 anni. Se ritieni che un bambino abbia fornito informazioni senza l’autorizzazione necessaria, contattaci affinché possiamo esaminare la situazione e porvi rimedio. I requisiti di età o di autorizzazione dei genitori relativi a un’attività specifica sono indicati nel suo regolamento.</p>
<h2>8. Sicurezza e aggiornamenti</h2>
<p>Utilizziamo controlli di accesso e altre misure tecniche e organizzative adeguate al servizio. Nessun mezzo di trasmissione o archiviazione è completamente privo di rischi. Gli aggiornamenti della presente informativa saranno pubblicati in questa pagina.</p>
<p><em>Ultimo aggiornamento: {{last_updated}}</em></p>
HTML],
    'cookie-policy' => ['title' => 'Cookie policy', 'content' => <<<'HTML'
<h2>1. Gestore e finalità</h2>
<p>{{legal_name}} gestisce <strong>{{site_name}}</strong>. I cookie e altre forme simili di archiviazione nel browser consentono al sito di funzionare, ricordano le tue preferenze e, se attivati e accettati, misurano l’utilizzo o servono alla pubblicità. Contatto: <a href="mailto:{{legal_email}}">{{legal_email}}</a>.</p>
<h2>2. Archiviazione necessaria</h2>
<p>L’archiviazione necessaria serve per il servizio richiesto, la sicurezza e le tue preferenze. La sua presenza dipende dalle pagine e dalle funzioni che utilizzi.</p>
<ul>
<li><code>PHPSESSID</code>: sessione del server, normalmente per la durata della sessione.</li>
<li><code>lang</code>: lingua scelta, fino a un anno; <code>locale</code>: preferenza di lingua, fino a 30 giorni.</li>
<li><code>musedock_cookies_accepted</code> e <code>musedock_cookie_*</code>: scelte sui cookie, fino a un anno.</li>
<li><code>cookie_consent_preferences</code> e <code>cookie_consent_given</code>: scelte sui cookie nell’archiviazione locale, finché non le modifichi o cancelli i dati del browser.</li>
</ul>
<!-- analytics-cookies-start -->
<h2>3. Statistiche facoltative</h2>
<p>Lo strumento di statistiche di MuseDock registra le pagine visitate, la provenienza, le informazioni sul dispositivo e sul browser e l’attività della visita. Le statistiche facoltative vengono attivate tramite i controlli del consenso ai cookie del sito.</p>
<ul>
<li><code>musedock_visitor</code> e <code>musedock_visitor_returning</code>: identificatori del browser e delle visite ripetute, fino a un anno.</li>
<li><code>musedock_session</code>, <code>musedock_session_start</code> e <code>musedock_bounce</code>: informazioni di sessione e di interazione nell’archiviazione di sessione, per la durata della sessione della scheda.</li>
<li><code>_musedock_vid</code>: identificatore del visitatore lato server, quando utilizzato, fino a due anni.</li>
</ul>
<p>Si tratta di identificatori statistici interni. L’uso dello strumento di MuseDock non comporta cookie di Google Analytics.</p>
<!-- analytics-cookies-end -->
<!-- no-analytics-notice-start -->
<h2>3. Statistiche</h2>
<p>I cookie statistici facoltativi non sono attivati nella configurazione attuale del sito. I registri tecnici del server utilizzati per il funzionamento e la sicurezza sono distinti da questi cookie facoltativi.</p>
<!-- no-analytics-notice-end -->
<!-- advertising-cookies-start -->
<h2>4. Pubblicità e terze parti</h2>
<p>I servizi pubblicitari possono utilizzare un’archiviazione di terze parti facoltativa per misurare o personalizzare gli annunci quando autorizzi questa categoria. Per la pubblicità di Google, consulta le <a href="https://policies.google.com/technologies/cookies" target="_blank" rel="noopener noreferrer">informazioni di Google sui cookie</a>. I nomi e i periodi di conservazione delle terze parti dipendono dal fornitore e dalle tue scelte.</p>
<!-- advertising-cookies-end -->
<h2>5. Gestire le tue scelte</h2>
<p>Puoi accettare o rifiutare i cookie facoltativi nel banner dei cookie e modificare o revocare la tua scelta in Impostazioni dei cookie, in fondo alla pagina. Puoi anche eliminare i cookie e l’archiviazione di sessione nelle impostazioni del browser. Il blocco dell’archiviazione necessaria può compromettere le funzioni che richiedi. I contenuti incorporati e le piattaforme esterne di account o di pagamento hanno le proprie informative.</p>
<p>Per maggiori informazioni sui dati personali e sui tuoi diritti, consulta la nostra <a href="/privacy">Informativa sulla privacy</a>.</p>
<p><em>Ultimo aggiornamento: {{last_updated}}</em></p>
HTML],
]];
