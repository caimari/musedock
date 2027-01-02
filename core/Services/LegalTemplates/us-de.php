<?php
// US-Rechtstexte auf Deutsch, übersetzt aus SharedUsLegalPagesService (Englisch).
// Gleiche Abschnitte, Marken <!-- … --> und {{placeholders}}. Schlüssel = Profil; ein fehlendes Profil erscheint auf Englisch.
return ['editorial' => [
    'aviso-legal' => ['title' => 'Impressum', 'content' => <<<'HTML'
<h2>1. Betreiber der Website</h2>
<p><strong>{{site_name}}</strong> wird betrieben von:</p>
<ul>
<li><strong>Firmenname:</strong> {{legal_name}}</li>
<li><strong>Gründungsstaat der Gesellschaft:</strong> {{us_state}}, Vereinigte Staaten</li>
<li><strong>Registrierung im Bundesstaat:</strong> {{legal_registry_data}}</li>
<li><strong>Anschrift:</strong> {{legal_address}}</li>
<li><strong>Kontakt:</strong> <a href="mailto:{{legal_email}}">{{legal_email}}</a></li>
</ul>
<h2>2. Über diese Website</h2>
<p>Diese Website veröffentlicht redaktionelle Inhalte. Namentlich gekennzeichnete Meinungen sind die ihrer Autorinnen und Autoren. Werbung und gesponserte Inhalte müssen klar gekennzeichnet sein.</p>
<h2>3. Geistiges Eigentum</h2>
<p>Texte, Bilder, Filme, Musik, Logos und Gestaltung der Website gehören {{legal_name}} oder den jeweiligen Rechteinhabern. Der Zugang zur Website überträgt kein Eigentum und berechtigt nicht zur Vervielfältigung oder Verbreitung geschützter Inhalte, außer soweit das Gesetz oder der Rechteinhaber es erlaubt.</p>
<h2>4. Informationen der Website und Links zu Dritten</h2>
<p>Wir bemühen uns um richtige und aktuelle Informationen. Verfügbarkeit und Inhalte können sich ändern. Verlinkte Websites werden von ihren eigenen Anbietern betrieben und haben eigene Bedingungen und Datenschutzpraktiken.</p>
<h2>5. Anwendbares Recht</h2>
<p>Für diese Hinweise gelten die anwendbaren Gesetze von {{us_state}} und das Bundesrecht der Vereinigten Staaten. Zwingende Verbraucher- oder Datenschutzrechte, die dir zustehen, bleiben davon unberührt.</p>
<h2>6. Kontakt</h2>
<p>Bei Fragen zum Betreiber oder zu diesen Hinweisen schreibe an <a href="mailto:{{legal_email}}">{{legal_email}}</a>. Informationen zu personenbezogenen Daten findest du in unserer <a href="/privacy">Datenschutzerklärung</a>.</p>
<p><em>Letzte Aktualisierung: {{last_updated}}</em></p>
HTML],
    'terms-and-conditions' => ['title' => 'Nutzungsbedingungen', 'content' => <<<'HTML'
<h2>1. Geltungsbereich</h2>
<p>Diese Bedingungen gelten für die Nutzung von <strong>{{site_name}}</strong>, betrieben von {{legal_name}}{{legal_address_parenthetical}}. Diese Website veröffentlicht redaktionelle Inhalte. Namentlich gekennzeichnete Meinungen sind die ihrer Autorinnen und Autoren. Werbung und gesponserte Inhalte müssen klar gekennzeichnet sein.</p>
<h2>2. Verantwortungsvolle Nutzung</h2>
<p>Nutze die Website nicht für rechtswidrige Zwecke, verletze keine Rechte anderer, übermittle keine irreführenden Informationen, versuche keinen unbefugten Zugriff und störe den Dienst nicht. Links und kurze Zitate müssen das geltende Urheberrecht beachten.</p>
<h2>3. Material und Vorschläge</h2>
<p>Das Einsenden eines Vorschlags oder von Material garantiert keine Veröffentlichung und überträgt keine Urheberrechte. Jede Erlaubnis zur Veröffentlichung richtet sich nach den vereinbarten redaktionellen Bedingungen. Du musst die nötigen Rechte an dem Material besitzen, das du einsendest.</p>
<!-- registration-start -->
<h2>Konten</h2>
<p>Wenn eine Kontoregistrierung möglich ist, mache richtige Angaben und bewahre deine Zugangsdaten sicher auf. Bei der Registrierung werden die verwendete Kontoplattform und die geltenden Kontobedingungen genannt. Wir können missbräuchliche Nutzung nach diesen Bedingungen und dem geltenden Recht einschränken.</p>
<!-- registration-end -->
<!-- paid-services-start -->
<h2>Käufe und kostenpflichtige Einreichungen</h2>
<p>Preis, Währung, Leistungsumfang und die geltenden Stornierungs- oder Erstattungsbedingungen müssen vor der Zahlung einsehbar sein. Für den jeweiligen Vorgang gelten die beim Kauf oder bei der Einreichung akzeptierten besonderen Bedingungen. Diese allgemeinen Bedingungen der Website ändern weder veröffentlichte Gebühren noch Teilnahmebedingungen oder bestehende Verträge.</p>
<!-- paid-services-end -->
<h2>4. Personenbezogene Daten und Cookies</h2>
<p>Informationen zur Datenverarbeitung und zu deinen Wahlmöglichkeiten findest du in unserer <a href="/privacy">Datenschutzerklärung</a> und unserer <a href="/cookie-policy">Cookie-Richtlinie</a>.</p>
<h2>5. Verfügbarkeit und Haftung</h2>
<p>Wir können die Website warten, aktualisieren oder vorübergehend unterbrechen. Diese Bedingungen schließen keine Haftung aus, die gesetzlich nicht ausgeschlossen werden kann, und beschränken deine zwingenden Verbraucherrechte nicht. Für Zusagen zu einzelnen Diensten gilt weiterhin der jeweilige Vertrag.</p>
<h2>6. Anwendbares Recht</h2>
<p>Für diese Bedingungen der Website gelten die anwendbaren Gesetze von {{us_state}} und das Bundesrecht der Vereinigten Staaten. Zwingende Rechte und der Zugang zu Gerichten, die dir nach geltendem Recht zustehen, bleiben erhalten.</p>
<h2>7. Änderungen und Kontakt</h2>
<p>Aktualisierungen dieser Bedingungen werden auf dieser Seite veröffentlicht. Änderungen wirken sich nicht rückwirkend auf eine angenommene Einreichung oder einen Dienstleistungsvertrag aus. Fragen: <a href="mailto:{{legal_email}}">{{legal_email}}</a>.</p>
<p><em>Letzte Aktualisierung: {{last_updated}}</em></p>
HTML],
    'privacy' => ['title' => 'Datenschutzerklärung', 'content' => <<<'HTML'
<p><strong>Website:</strong> {{site_name}}. <strong>Verantwortlicher:</strong> {{legal_name}}, {{us_state}}, Vereinigte Staaten. <strong>Anschrift:</strong> {{legal_address}}. <strong>Kontakt zum Datenschutz:</strong> <a href="mailto:{{legal_email}}">{{legal_email}}</a>.</p>
<h2>1. Informationen, die wir verarbeiten</h2>
<ul>
<li><strong>Nachrichten und Formulare:</strong> Name, E-Mail-Adresse, Nachricht, Anhänge und weitere Informationen, die du uns senden möchtest. Wenn du einen Vorschlag einsendest, verwenden wir die Informationen, die wir brauchen, um ihn zu prüfen und zu beantworten.</li>
<li><strong>Technische Informationen:</strong> IP-Adresse, Angaben zu Browser und Gerät, aufgerufene Seiten, Zeitpunkte und Sicherheitsprotokolle, die für Betrieb und Schutz der Website nötig sind.</li>
<li><strong>Optionale Funktionen:</strong> sofern verfügbar und genutzt, Newsletter-Anmeldungen, Kommentare oder andere Einsendungen sowie die Informationen, die nötig sind, um sie zu verwalten und deine Einstellungen zu speichern.</li>

<!-- registration-start -->
<li><strong>Konten:</strong> die von dir angegebenen Konto- und Profildaten sowie Authentifizierung und Dienstaktivität, die zur Verwaltung deines Zugangs nötig sind.</li>
<!-- registration-end -->
<!-- paid-services-start -->
<li><strong>Zahlungsvorgänge:</strong> Bestellung oder Einreichung, Rechnungsdaten, Betrag, Zahlungsreferenz und Status, die nötig sind, um den Dienst zu erbringen und vorgeschriebene Unterlagen aufzubewahren. Zahlungen wickelt der beim Bezahlen genannte Anbieter nach seiner eigenen Datenschutzerklärung ab.</li>
<!-- paid-services-end -->
</ul>
<h2>2. Zwecke und Wahlmöglichkeiten</h2>
<p>Wir verwenden Informationen, um Anfragen zu beantworten, die von dir gewünschten Dienste zu erbringen, Vorschläge oder Einreichungen zu prüfen, optionale Abonnements zu verwalten, die Website zu schützen und geltende rechtliche Pflichten zu erfüllen. Werbliche Abonnements und optionale Cookies steuerst du über die angezeigten Wahlmöglichkeiten; sie sind nicht erforderlich, um uns einfach nur zu kontaktieren.</p>
<!-- eu-start -->
<p>Soweit das Datenschutzrecht der EU oder des Vereinigten Königreichs gilt, sind die Rechtsgrundlagen: Einwilligung für optionale Cookies und Abonnements; vorvertragliche Maßnahmen auf deine Anfrage und Vertragserfüllung; berechtigte Interessen wie Sicherheit und die Beantwortung von Anfragen; sowie geltende rechtliche Pflichten. Du kannst deine Einwilligung widerrufen, ohne dass die Rechtmäßigkeit der bisherigen Verarbeitung berührt wird.</p>
<!-- eu-end -->
<h2>3. Dienstleister und Weitergabe</h2>
<p>Informationen werden von den Dienstleistern verarbeitet, die für den Betrieb der Website und den gewünschten Dienst nötig sind, etwa für Hosting, Sicherheit, E-Mail und, sofern genutzt, Registrierungs- und Zahlungsplattformen. Wir können Informationen weitergeben, wenn das Gesetz es verlangt oder es zum Schutz von Rechten nötig ist. Ein Link zu einem Dritten allein meldet dich nicht bei diesem Anbieter an.</p>
<!-- advertising-privacy-start -->
<p>Wenn Werbung angezeigt wird, können Werbeanbieter wie Google über optionale Werbetechnologien Browser- und Geräteinformationen erhalten. Siehe die <a href="https://policies.google.com/technologies/ads" target="_blank" rel="noopener noreferrer">Informationen von Google zur Werbung</a> und die Auswahl in den Cookie-Einstellungen.</p>
<!-- advertising-privacy-end -->
<h2>4. Ort der Verarbeitung und Speicherdauer</h2>
<p>Informationen können in den Vereinigten Staaten, in der Europäischen Union und in Ländern verarbeitet werden, in denen unsere Dienstleister tätig sind. Für die internationale Verarbeitung gelten weiterhin die anwendbaren Datenschutzanforderungen. Wir bewahren Informationen für den Zweck auf, für den sie erhoben wurden, sowie für geltende Anforderungen an Buchhaltung, Sicherheit oder Ansprüche; die Dauer hängt von der Art der Information ab. Du kannst die Löschung verlangen, ausgenommen gesetzlich vorgeschriebene Unterlagen.</p>
<h2>5. Deine Rechte und Kontakt</h2>
<p>Schreibe an <a href="mailto:{{legal_email}}">{{legal_email}}</a>, wenn du Fragen zu deinen Informationen hast oder Auskunft, Berichtigung oder Löschung verlangen möchtest. Je nach anwendbarem Recht kannst du außerdem widersprechen, die Verarbeitung einschränken lassen, eine übertragbare Kopie erhalten oder bestimmte Werbenutzungen ablehnen. Wir können angemessene Angaben verlangen, um deine Identität zu prüfen, und antworten innerhalb der geltenden gesetzlichen Frist. Wir benachteiligen dich nicht, wenn du geschützte Rechte ausübst.</p>
<!-- eu-start -->
<p>Soweit das Datenschutzrecht der EU oder des Vereinigten Königreichs gilt, kannst du dich auch bei der zuständigen Datenschutzbehörde beschweren.</p>
<!-- eu-end -->
<h2>6. Cookies und Browsersignale</h2>
<p>Unsere <a href="/cookie-policy">Cookie-Richtlinie</a> erklärt die Speicherung im Browser und die optionale Analyse. Du kannst deine Auswahl zu optionalen Cookies in den Cookie-Einstellungen prüfen oder widerrufen. Diese Website ändert ihre Cookie-Einstellungen derzeit nicht aufgrund des Do-Not-Track-Signals des Browsers.</p>
<h2>7. Kinder</h2>
<p>Die Website richtet sich nicht an Kinder unter 13 Jahren. Wenn du glaubst, dass ein Kind ohne die nötige Erlaubnis Informationen übermittelt hat, schreibe uns, damit wir den Fall prüfen und beheben können. Alters- oder Zustimmungsanforderungen für eine bestimmte Aktivität stehen in deren eigenen Regeln.</p>
<h2>8. Sicherheit und Aktualisierungen</h2>
<p>Wir setzen Zugriffskontrollen und weitere technische und organisatorische Maßnahmen ein, die dem Dienst angemessen sind. Keine Übertragungs- oder Speichermethode ist völlig risikofrei. Aktualisierungen dieser Erklärung werden auf dieser Seite veröffentlicht.</p>
<p><em>Letzte Aktualisierung: {{last_updated}}</em></p>
HTML],
    'cookie-policy' => ['title' => 'Cookie-Richtlinie', 'content' => <<<'HTML'
<h2>1. Betreiber und Zweck</h2>
<p>{{legal_name}} betreibt <strong>{{site_name}}</strong>. Cookies und ähnliche Speicher im Browser halten die Website funktionsfähig, merken sich Einstellungen und messen, sofern aktiviert und akzeptiert, die Nutzung oder unterstützen Werbung. Kontakt: <a href="mailto:{{legal_email}}">{{legal_email}}</a>.</p>
<h2>2. Notwendige Speicherung</h2>
<p>Die notwendige Speicherung dient dem gewünschten Dienst, der Sicherheit und deinen Einstellungen. Was gespeichert wird, hängt von den genutzten Seiten und Funktionen ab.</p>
<ul>
<li><code>PHPSESSID</code>: Serversitzung, normalerweise für die Dauer der Sitzung.</li>
<li><code>lang</code>: gewählte Sprache, bis zu einem Jahr; <code>locale</code>: Spracheinstellung, bis zu 30 Tage.</li>
<li><code>musedock_cookies_accepted</code> und <code>musedock_cookie_*</code>: Cookie-Auswahl, bis zu einem Jahr.</li>
<li><code>cookie_consent_preferences</code> und <code>cookie_consent_given</code>: Cookie-Auswahl im lokalen Speicher, bis du sie änderst oder den Browserspeicher löschst.</li>
</ul>
<!-- analytics-cookies-start -->
<h2>3. Optionale Analyse</h2>
<p>Die Analyse von MuseDock erfasst besuchte Seiten, Herkunft des Besuchs, Geräte- und Browserinformationen und die Aktivität während des Besuchs. Die optionale Analyse wird über die Cookie-Einwilligung der Website aktiviert.</p>
<ul>
<li><code>musedock_visitor</code> und <code>musedock_visitor_returning</code>: Kennungen für Browser und wiederkehrende Besuche, bis zu einem Jahr.</li>
<li><code>musedock_session</code>, <code>musedock_session_start</code> und <code>musedock_bounce</code>: Sitzungs- und Interaktionsdaten im Sitzungsspeicher, für die Dauer der Tab-Sitzung.</li>
<li><code>_musedock_vid</code>: serverseitige Besucherkennung, sofern verwendet, bis zu zwei Jahre.</li>
</ul>
<p>Es handelt sich um eigene Analysekennungen. Die Nutzung der Analyse von MuseDock bedeutet nicht, dass Cookies von Google Analytics verwendet werden.</p>
<!-- analytics-cookies-end -->
<!-- no-analytics-notice-start -->
<h2>3. Analyse</h2>
<p>Optionale Analyse-Cookies sind in der aktuellen Konfiguration der Website nicht aktiviert. Technische Serverprotokolle für Betrieb und Sicherheit sind von optionalen Analyse-Cookies getrennt.</p>
<!-- no-analytics-notice-end -->
<!-- advertising-cookies-start -->
<h2>4. Werbung und Dritte</h2>
<p>Werbedienste können optionale Speicher Dritter verwenden, um Anzeigen zu messen oder zu personalisieren, wenn du diese Kategorie zulässt. Zur Werbung von Google siehe die <a href="https://policies.google.com/technologies/cookies" target="_blank" rel="noopener noreferrer">Cookie-Informationen von Google</a>. Namen und Speicherdauern bei Dritten hängen vom Anbieter und von deiner Auswahl ab.</p>
<!-- advertising-cookies-end -->
<h2>5. Auswahl verwalten</h2>
<p>Du kannst optionale Cookies im Cookie-Hinweis akzeptieren oder ablehnen und deine Auswahl über die Cookie-Einstellungen in der Fußzeile ändern oder widerrufen. Außerdem kannst du Cookies und Sitzungsspeicher in den Einstellungen deines Browsers löschen. Das Blockieren notwendiger Speicherung kann gewünschte Funktionen beeinträchtigen. Eingebettete Inhalte sowie externe Konto- oder Zahlungsplattformen haben eigene Hinweise.</p>
<p>Informationen zu personenbezogenen Daten und deinen Rechten findest du in unserer <a href="/privacy">Datenschutzerklärung</a>.</p>
<p><em>Letzte Aktualisierung: {{last_updated}}</em></p>
HTML],
]];
