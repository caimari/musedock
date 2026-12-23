<?php
// EU-Rechtstexte auf Deutsch (Übersetzung der spanischen Vorlagen)
return [
            'cookie-policy' => [
                'title' => 'Cookie-Richtlinie',
                'content' => <<<'HTML'
<h2>1. Verantwortlicher für die Verwendung von Cookies</h2>
<p>Verantwortlich für die Verwendung von Cookies auf dieser Website ist <strong>{{legal_name}}</strong>, Inhaber von <strong>{{site_name}}</strong>. Weitere Informationen findest du in unserem <a href="/aviso-legal">Impressum</a> und in unserer <a href="/privacy">Datenschutzerklärung</a>.</p>

<h2>2. Was sind Cookies?</h2>
<p>Cookies sind kleine Textdateien, die Websites auf deinem Gerät (Computer, Tablet oder Smartphone) speichern, wenn du sie besuchst. Sie ermöglichen es der Website, sich deine Aktionen und Einstellungen über einen bestimmten Zeitraum zu merken.</p>

<h2>3. Rechtsgrundlage für die Verwendung von Cookies</h2>
<p>Technisch notwendige Cookies werden auf Grundlage des berechtigten Interesses des Verantwortlichen bzw. der Erforderlichkeit zur Erbringung des vom Nutzer angeforderten Dienstes gesetzt (Art. 6 Abs. 1 lit. f DSGVO). Sie erfordern keine vorherige Einwilligung.</p>
<!-- analytics-cookies-start -->
<p>Analyse- und Drittanbieter-Cookies erfordern die vorherige, informierte Einwilligung des Nutzers (Art. 6 Abs. 1 lit. a DSGVO, Art. 22.2 LSSI-CE, spanisches Gesetz über Dienste der Informationsgesellschaft). Diese Einwilligung wird über das Cookie-Banner eingeholt, das beim ersten Besuch der Website angezeigt wird.</p>
<!-- analytics-cookies-end -->

<h2>4. Welche Cookies wir verwenden</h2>

<h3>Technische Cookies (unbedingt erforderlich)</h3>
<p>Diese Cookies sind für den Betrieb der Website unerlässlich. Sie erfordern keine Einwilligung und können nicht deaktiviert werden.</p>
<table>
<thead>
<tr><th>Cookie</th><th>Anbieter</th><th>Zweck</th><th>Speicherdauer</th></tr>
</thead>
<tbody>
<tr><td><code>PHPSESSID</code></td><td>Eigenes Cookie</td><td>Sitzungskennung des Servers. Erforderlich, um die Sitzung des Nutzers aufrechtzuerhalten.</td><td>Sitzung</td></tr>
<tr><td><code>musedock_lang</code></td><td>Eigenes Cookie</td><td>Speichert die vom Nutzer gewählte Spracheinstellung.</td><td>1 Jahr</td></tr>
<tr><td><code>musedock_cookies_accepted</code></td><td>Eigenes Cookie</td><td>Speichert, ob der Nutzer mit dem Cookie-Hinweis interagiert hat.</td><td>1 Jahr</td></tr>
<tr><td><code>musedock_cookie_analytics</code></td><td>Eigenes Cookie</td><td>Speichert die Einstellung des Nutzers zu Analyse-Cookies.</td><td>1 Jahr</td></tr>
</tbody>
</table>

<!-- analytics-cookies-start -->
<h3>Analyse-Cookies (einwilligungspflichtig)</h3>
<p>Diese Cookies ermöglichen es, Besucher zu erkennen und zu zählen und zu analysieren, wie sie sich auf der Website bewegen. Sie werden nur gesetzt, wenn der Nutzer sie über das Einwilligungsbanner ausdrücklich akzeptiert.</p>
<table>
<thead>
<tr><th>Cookie</th><th>Anbieter</th><th>Zweck</th><th>Speicherdauer</th></tr>
</thead>
<tbody>
<tr><td><code>_ga</code></td><td>Google (Drittanbieter)</td><td>Unterscheidet einzelne Nutzer anhand einer zufällig generierten Kennung.</td><td>2 Jahre</td></tr>
<tr><td><code>_ga_*</code></td><td>Google (Drittanbieter)</td><td>Speichert den Sitzungsstatus in Google Analytics.</td><td>2 Jahre</td></tr>
<tr><td><code>_gid</code></td><td>Google (Drittanbieter)</td><td>Unterscheidet Nutzer und begrenzt die Anfragerate.</td><td>24 Stunden</td></tr>
</tbody>
</table>
<p>Die Cookies von Google Analytics können eine Übermittlung von Daten an Server der Google LLC (USA) mit sich bringen, die auf die Standardvertragsklauseln der Europäischen Kommission gestützt wird. Weitere Informationen: <a href="https://policies.google.com/privacy" target="_blank" rel="noopener">Datenschutzerklärung von Google</a>.</p>
<!-- analytics-cookies-end -->

<!-- no-analytics-notice-start -->
<h3>Analyse-Cookies</h3>
<p>Derzeit verwendet diese Website <strong>keine Analyse- oder Drittanbieter-Cookies</strong>. Nutzungsstatistiken werden durch die Auswertung der Server-Logdateien gewonnen, ohne zusätzliche Cookies im Browser des Nutzers zu setzen.</p>
<p>Sollten künftig Analyse- oder Performance-Cookies aktiviert werden, wird der Nutzer darüber informiert und vor dem Setzen um seine vorherige Einwilligung gebeten. Diese Richtlinie wird dann entsprechend aktualisiert.</p>
<!-- no-analytics-notice-end -->

<!-- advertising-cookies-start -->
<h3>Werbe-Cookies (einwilligungspflichtig)</h3>
<p>Diese Website nutzt Werbedienste von Drittanbietern, die Cookies auf deinem Gerät speichern können, um dir relevante Anzeigen auf Grundlage deiner Interessen und deiner früheren Besuche auf dieser und anderen Websites anzuzeigen. Sie werden nur gesetzt, wenn du nicht notwendige Cookies über das Einwilligungsbanner akzeptierst.</p>
<table>
<thead>
<tr><th>Cookie</th><th>Anbieter</th><th>Zweck</th><th>Speicherdauer</th></tr>
</thead>
<tbody>
<tr><td><code>__gads</code></td><td>Google (Drittanbieter)</td><td>Misst Interaktionen mit den Anzeigen auf der Website und verhindert, dass dieselben Anzeigen wiederholt eingeblendet werden.</td><td>13 Monate</td></tr>
<tr><td><code>__gpi</code></td><td>Google (Drittanbieter)</td><td>Speichert Informationen, um personalisierte Anzeigen auszuspielen.</td><td>13 Monate</td></tr>
<tr><td><code>IDE</code></td><td>Google DoubleClick (Drittanbieter)</td><td>Wird verwendet, um personalisierte Anzeigen auszuspielen und die Wirksamkeit von Werbekampagnen zu messen.</td><td>13 Monate</td></tr>
<tr><td><code>test_cookie</code></td><td>Google DoubleClick (Drittanbieter)</td><td>Prüft, ob der Browser des Nutzers Cookies unterstützt.</td><td>15 Minuten</td></tr>
</tbody>
</table>
<p>Die Werbe-Cookies von Google können eine Übermittlung von Daten an Server der Google LLC (USA) mit sich bringen, die auf die Standardvertragsklauseln der Europäischen Kommission gestützt wird. Weitere Informationen: <a href="https://policies.google.com/technologies/ads" target="_blank" rel="noopener">Wie Google Cookies in der Werbung verwendet</a>.</p>
<p>Du kannst personalisierte Werbung ablehnen, indem du die <a href="https://adssettings.google.com/" target="_blank" rel="noopener">Google-Anzeigeneinstellungen</a> oder die Website <a href="https://optout.aboutads.info/" target="_blank" rel="noopener">Your Online Choices</a> besuchst.</p>
<!-- advertising-cookies-end -->

<h2>5. Wie kannst du Cookies verwalten?</h2>
<p>Du kannst deine Cookie-Einstellungen jederzeit verwalten:</p>
<ul>
<li><strong>Auf dieser Website:</strong> Klicke in der Fußzeile auf „Cookie-Einstellungen“, um deine Einstellungen zu prüfen und zu ändern.</li>
<li><strong>In deinem Browser:</strong> Du kannst ihn so einstellen, dass Cookies abgelehnt, vorhandene Cookies gelöscht oder du vor dem Setzen eines Cookies benachrichtigt wirst.</li>
</ul>
<!-- analytics-cookies-start -->
<p>Du kannst deine Einwilligung in nicht notwendige Cookies jederzeit genauso einfach widerrufen, wie du sie erteilt hast. Der Widerruf der Einwilligung berührt nicht die Rechtmäßigkeit der bis zum Widerruf erfolgten Verarbeitung.</p>
<!-- analytics-cookies-end -->
<p>Bitte beachte, dass das Löschen technischer Cookies die ordnungsgemäße Funktion der Website beeinträchtigen kann.</p>

<h2>6. Kontakt</h2>
<p>Bei Fragen zu dieser Cookie-Richtlinie:</p>
<ul>
<li>E-Mail: <a href="mailto:{{legal_email}}">{{legal_email}}</a></li>
</ul>

<p><em>Letzte Aktualisierung: {{last_updated}}</em></p>
HTML
            ],

            'terms-and-conditions' => [
                'title' => 'Nutzungsbedingungen',
                'content' => <<<'HTML'
<style>.legal-autonumber{counter-reset:legal-section}.legal-autonumber>h2::before{counter-increment:legal-section;content:counter(legal-section) ". "}</style>
<div class="legal-autonumber">
<p>Diese Nutzungsbedingungen regeln den Zugang zur und die Nutzung der Website <strong>{{site_name}}</strong>, deren Inhaber <strong>{{legal_name}}</strong> ist. Mit dem Zugriff auf und der Nutzung dieser Website erklärt sich der Nutzer mit diesen Bedingungen einverstanden. Wenn du nicht einverstanden bist, bitten wir dich, die Website nicht zu nutzen.</p>
<p>Informationen zur Verarbeitung personenbezogener Daten findest du in unserer <a href="/privacy">Datenschutzerklärung</a>. Angaben zum Inhaber findest du im <a href="/aviso-legal">Impressum</a>.</p>

<h2>Nutzung der Website</h2>
<p>Der Nutzer verpflichtet sich, die Website im Einklang mit dem Gesetz, diesen Nutzungsbedingungen und den allgemein anerkannten Gepflogenheiten im Internet zu nutzen. Untersagt ist insbesondere:</p>
<ul>
<li>die Website zu rechtswidrigen Zwecken oder entgegen der öffentlichen Ordnung zu nutzen;</li>
<li>zu versuchen, ohne Berechtigung auf geschützte Bereiche der Website zuzugreifen;</li>
<li>Viren, Malware oder sonstigen schädlichen Code einzuschleusen;</li>
<li>Handlungen vorzunehmen, die den normalen Betrieb der Website beschädigen, überlasten oder behindern können;</li>
<li>Kommentare mit rechtswidrigen, verleumderischen oder beleidigenden Inhalten, Spam oder Inhalten, die Rechte Dritter verletzen, zu veröffentlichen.</li>
</ul>

<h2>Geistiges Eigentum und gewerbliche Schutzrechte</h2>
<p>Die Rechte des geistigen Eigentums und die gewerblichen Schutzrechte an den Inhalten dieser Website stehen <strong>{{legal_name}}</strong> oder den jeweiligen rechtmäßigen Inhabern zu, wie im <a href="/aviso-legal">Impressum</a> näher ausgeführt. Ihre Vervielfältigung, Verbreitung oder Bearbeitung ohne ausdrückliche Genehmigung ist untersagt.</p>

<!-- registration-start -->
<h2>Registrierung und Nutzerkonten</h2>

<h3>Kontoerstellung</h3>
<p>Für den Zugang zu bestimmten Funktionen der Website kann es erforderlich sein, ein Nutzerkonto anzulegen. Der Nutzer verpflichtet sich,</p>
<ul>
<li>bei der Registrierung wahrheitsgemäße, aktuelle und vollständige Angaben zu machen;</li>
<li>seine Zugangsdaten vertraulich zu behandeln;</li>
<li>jede unbefugte Nutzung seines Kontos unverzüglich zu melden.</li>
</ul>

<h3>Zulässige Nutzung</h3>
<p>Der Nutzer ist für alle Aktivitäten verantwortlich, die über sein Konto erfolgen. Untersagt ist es,</p>
<ul>
<li>Konten mit falschen Angaben oder unter der Identität Dritter anzulegen;</li>
<li>Zugangsdaten an Dritte weiterzugeben;</li>
<li>das Konto zu nutzen, um rechtswidrige, beleidigende oder die Rechte Dritter verletzende Inhalte zu versenden.</li>
</ul>

<h3>Sperrung und Kündigung</h3>
<p><strong>{{legal_name}}</strong> behält sich das Recht vor, Nutzerkonten, die gegen diese Bedingungen verstoßen, nach vorheriger Benachrichtigung zu sperren oder zu löschen, außer in dringenden Fällen oder bei schwerwiegenden Verstößen. Der Nutzer kann die Löschung seines Kontos jederzeit verlangen, indem er sich an uns wendet.</p>
<!-- registration-end -->

<!-- paid-services-start -->
<h2>Vertragsbedingungen</h2>

<h3>Preise und Rechnungsstellung</h3>
<p>Die Preise der angebotenen Dienstleistungen oder Produkte sind auf der Website angegeben und enthalten, sofern nicht anders angegeben, die geltenden Steuern. <strong>{{legal_name}}</strong> behält sich das Recht vor, die Preise jederzeit zu ändern; bereits bestätigte Bestellungen bleiben davon unberührt.</p>

<h3>Bestellvorgang</h3>
<p>Der Vertrag über Dienstleistungen kommt durch die Annahme der Bestellung durch den Nutzer und die Zahlungsbestätigung zustande. Ein Kaufbeleg wird an die angegebene E-Mail-Adresse gesendet.</p>

<h3>Erstattungsrichtlinie</h3>
<p>Erstattungen werden nach den geltenden Vorschriften abgewickelt. Bei digitalen Dienstleistungen erkennt der Nutzer an, dass er sein Widerrufsrecht verlieren kann, sobald die Leistungserbringung mit seiner ausdrücklichen Zustimmung begonnen hat.</p>

<h3>Widerrufsrecht</h3>
<p>Nach den europäischen Verbraucherschutzvorschriften steht Nutzern, die Verbraucher sind, ein Widerrufsrecht von 14 Kalendertagen ab Vertragsschluss zu, ohne dass sie Gründe angeben müssen. Insbesondere gilt das Widerrufsrecht gemäß Artikel 103 Buchstabe m des spanischen Königlichen Gesetzesdekrets 1/2007 (Real Decreto Legislativo 1/2007) nicht für die Lieferung digitaler Inhalte, die nicht auf einem körperlichen Datenträger bereitgestellt werden, wenn mit der Ausführung mit vorheriger ausdrücklicher Zustimmung des Verbrauchers und seiner Kenntnisnahme begonnen wurde, dass er dadurch sein Widerrufsrecht verliert. Um dieses Recht in den Fällen auszuüben, in denen es besteht, wende dich an uns unter <a href="mailto:{{legal_email}}">{{legal_email}}</a>.</p>
<!-- paid-services-end -->

<h2>Links zu Dritten</h2>
<p>Diese Website kann Links zu Websites Dritter enthalten. <strong>{{legal_name}}</strong> hat keinen Einfluss auf diese Websites und übernimmt keine Verantwortung für deren Inhalte oder Datenschutzrichtlinien. Näheres dazu findest du im <a href="/aviso-legal">Impressum</a>.</p>

<h2>Haftungsbeschränkung</h2>
<p><strong>{{legal_name}}</strong> garantiert weder die ununterbrochene Verfügbarkeit der Website noch die Fehlerfreiheit ihrer Inhalte. Die Nutzung der veröffentlichten Informationen und Materialien erfolgt ausschließlich auf eigene Verantwortung des Nutzers. <strong>{{legal_name}}</strong> haftet in keinem Fall für indirekte Schäden, Neben- oder Folgeschäden, die aus der Nutzung der Website entstehen.</p>

<h2>Änderungen</h2>
<p>Wir behalten uns das Recht vor, diese Nutzungsbedingungen jederzeit zu ändern. Änderungen treten mit ihrer Veröffentlichung auf der Website in Kraft. Die weitere Nutzung der Website nach Veröffentlichung von Änderungen gilt als Zustimmung zu den neuen Bedingungen.</p>

<h2>Anwendbares Recht und Gerichtsstand</h2>
<p>Diese Nutzungsbedingungen unterliegen spanischem Recht. Für die Beilegung etwaiger Streitigkeiten unterwerfen sich die Parteien den nach geltendem Recht zuständigen Gerichten, unbeschadet der Bestimmungen des geltenden Verbraucherschutzrechts.</p>

<h2>Kontakt</h2>
<p>Bei Fragen zu diesen Bedingungen:</p>
<ul>
<li>E-Mail: <a href="mailto:{{legal_email}}">{{legal_email}}</a></li>
</ul>
</div>

<p><em>Letzte Aktualisierung: {{last_updated}}</em></p>
HTML
            ],

            'aviso-legal' => [
                'title' => 'Impressum',
                'content' => <<<'HTML'
<h2>1. Angaben zum Anbieter</h2>
<p>Gemäß Artikel 10 des spanischen Gesetzes Ley 34/2002 vom 11. Juli über Dienste der Informationsgesellschaft und den elektronischen Geschäftsverkehr (LSSI-CE) informieren wir die Nutzer über die Angaben zum Inhaber dieser Website:</p>
<ul>
<li><strong>Name/Firma:</strong> {{legal_name}}</li>
<li><strong>NIF/CIF:</strong> {{legal_nif}}</li>
<li><strong>Anschrift:</strong> {{legal_address}}</li>
<li><strong>E-Mail:</strong> <a href="mailto:{{legal_email}}">{{legal_email}}</a></li>
<li><strong>Eingetragen in:</strong> {{legal_registry_data}}</li>
</ul>

<h2>2. Gegenstand und Geltungsbereich</h2>
<p>Dieses Impressum regelt den Zugang zur und die Nutzung der Website <strong>{{site_name}}</strong>. Mit dem Zugriff auf die Website akzeptierst du diese Bedingungen vollständig und vorbehaltlos.</p>

<h2>3. Geistiges Eigentum und gewerbliche Schutzrechte</h2>
<p>Alle Inhalte der Website (Texte, Bilder, Design, Quellcode, Logos, Marken usw.) sind Eigentum von <strong>{{legal_name}}</strong> oder der jeweiligen rechtmäßigen Inhaber und durch die geltenden Vorschriften über geistiges Eigentum und gewerbliche Schutzrechte geschützt.</p>
<p>Die Vervielfältigung, Verbreitung, öffentliche Wiedergabe oder Bearbeitung dieser Inhalte ohne ausdrückliche Genehmigung des Rechteinhabers ist untersagt.</p>

<h2>4. Haftung</h2>
<p><strong>{{legal_name}}</strong>, Inhaber von <strong>{{site_name}}</strong>, haftet nicht für Schäden, die aus der Nutzung der Inhalte der Website entstehen können, und ebenso wenig für eine fehlende Verfügbarkeit oder Kontinuität des Dienstes. Der Nutzer ist für seine Nutzung der Website allein verantwortlich.</p>

<h2>5. Linkrichtlinie</h2>
<p>Die Website kann Links zu Websites Dritter enthalten. <strong>{{legal_name}}</strong> hat keinen Einfluss auf diese Websites und übernimmt keine Verantwortung für deren Inhalte. Das Setzen eines Links bedeutet keine Billigung oder Empfehlung der verlinkten Website.</p>

<h2>6. Anwendbares Recht und Gerichtsstand</h2>
<p>Diese Bedingungen unterliegen dem geltenden spanischen Recht. Für die Beilegung etwaiger Streitigkeiten aus dem Zugang zu oder der Nutzung dieser Website unterwerfen sich die Parteien den nach geltendem Recht zuständigen Gerichten, unbeschadet der Bestimmungen des geltenden Verbraucherschutzrechts.</p>

<h2>7. Kontakt</h2>
<p>Bei Fragen zu diesem Impressum kannst du uns hier erreichen:</p>
<ul>
<li>E-Mail: <a href="mailto:{{legal_email}}">{{legal_email}}</a></li>
</ul>

<p><em>Letzte Aktualisierung: {{last_updated}}</em></p>
HTML
            ],

            'privacy' => [
                'title' => 'Datenschutzerklärung',
                'content' => <<<'HTML'
<p>Diese Datenschutzerklärung informiert dich über die Verarbeitung deiner personenbezogenen Daten über die Website <strong>{{site_name}}</strong>.</p>

<h2>1. Verantwortlicher</h2>
<ul>
<li><strong>Verantwortlicher:</strong> {{legal_name}}</li>
<li><strong>NIF/CIF:</strong> {{legal_nif}}</li>
<li><strong>Anschrift:</strong> {{legal_address}}</li>
<li><strong>E-Mail:</strong> <a href="mailto:{{legal_email}}">{{legal_email}}</a></li>
<li><strong>Eingetragen in:</strong> {{legal_registry_data}}</li>
</ul>
<p>Weitere Angaben zum Inhaber findest du in unserem <a href="/aviso-legal">Impressum</a>.</p>

<h2>2. Welche Daten wir erheben</h2>

<h3>Von dir bereitgestellte Daten</h3>
<p>Wir können personenbezogene Daten erheben, die du uns direkt über Kontaktformulare, Abonnements oder Registrierungen mitteilst:</p>
<ul>
<li>Vor- und Nachname</li>
<li>E-Mail-Adresse</li>
<li>Telefonnummer (falls angegeben)</li>
<li>Daten aus Blog-Kommentaren (Name, E-Mail, optionale Website, Inhalt des Kommentars sowie automatisch die IP-Adresse und der Browser, von denen aus er gesendet wird)</li>
<li>Alle sonstigen Informationen, die du uns freiwillig mitteilst</li>
</ul>
<p>Die E-Mail-Adresse eines Kommentars wird ausschließlich zur Moderation und zur Spam-Abwehr verwendet (zum Beispiel, um Personen zu erkennen, die bereits freigegebene Kommentare haben). Sie wird weder öffentlich angezeigt noch genutzt, um dir Mitteilungen zu senden, es sei denn, du abonnierst diese separat über das dafür vorgesehene Formular und mit gesonderter Einwilligung.</p>

<h3>Automatisch erhobene Daten</h3>
<p>Beim Besuch dieser Website können wir automatisch bestimmte technische Informationen erheben:</p>
<ul>
<li>IP-Adresse (nach Möglichkeit anonymisiert)</li>
<li>Browsertyp und Betriebssystem</li>
<li>Besuchte Seiten, Verweildauer und Navigationsmuster</li>
<li>Cookie-Daten (siehe unsere <a href="/cookie-policy">Cookie-Richtlinie</a>)</li>
</ul>
<p>Unser Server protokolliert Zugriffsdaten (IP-Adresse, Datum/Uhrzeit, aufgerufene Seiten, User-Agent) zu Sicherheitszwecken und für interne statistische Auswertungen, ohne zusätzliche Cookies im Browser des Nutzers zu setzen.</p>

<h2>3. Zwecke und Rechtsgrundlagen der Verarbeitung</h2>
<p>Wir verarbeiten deine personenbezogenen Daten zu den folgenden Zwecken und stützen uns dabei auf die angegebenen Rechtsgrundlagen nach Artikel 6 DSGVO:</p>
<table>
<thead>
<tr><th>Zweck</th><th>Rechtsgrundlage</th></tr>
</thead>
<tbody>
<tr><td>Beantwortung von Anfragen und Kontaktanliegen</td><td>Einwilligung der betroffenen Person (Art. 6 Abs. 1 lit. a)</td></tr>
<tr><td>Versand des Newsletters, wenn du ihn abonnierst: Neuigkeiten, Ausschreibungen, Angebote und Einladungen von Partnerfestivals, -veranstaltungen, -plattformen und -diensten (wir versenden sie selbst; deine E-Mail-Adresse geben wir niemals an Partner weiter)</td><td>Einwilligung der betroffenen Person (Art. 6 Abs. 1 lit. a)</td></tr>
<tr><td>Verwaltung und Moderation von Blog-Kommentaren</td><td>Einwilligung der betroffenen Person (Art. 6 Abs. 1 lit. a) und berechtigtes Interesse an der Verhinderung von Spam und Missbrauch (Art. 6 Abs. 1 lit. f)</td></tr>
<tr><td>Analyse der Website-Nutzung und Verbesserung des Angebots</td><td>Berechtigtes Interesse des Verantwortlichen (Art. 6 Abs. 1 lit. f)</td></tr>
<tr><td>Erfüllung steuerlicher und gesetzlicher Pflichten</td><td>Rechtliche Verpflichtung (Art. 6 Abs. 1 lit. c)</td></tr>
<tr><td>Betrugsprävention und Sicherheit der Website</td><td>Berechtigtes Interesse des Verantwortlichen (Art. 6 Abs. 1 lit. f)</td></tr>
</tbody>
</table>

<h2>4. Speicherdauer</h2>
<p>Personenbezogene Daten werden so lange gespeichert, wie es für den Zweck, zu dem sie erhoben wurden, erforderlich ist, und anschließend für die Dauer der geltenden gesetzlichen Verjährungsfristen:</p>
<ul>
<li><strong>Kontaktdaten:</strong> solange die Beziehung zum Nutzer besteht oder bis er ihre Löschung verlangt.</li>
<li><strong>Kommentardaten:</strong> solange der Kommentar veröffentlicht bleibt oder bis zu einem Löschantrag, sofern keine gesetzliche Aufbewahrungspflicht besteht. Kommentare, ob veröffentlicht oder noch ausstehend, und die zugehörigen Daten (E-Mail, IP-Adresse und Browser) werden nur gelöscht, wenn die Person, die sie verfasst hat, dies ausdrücklich verlangt (du kannst das jederzeit über den in dieser Erklärung genannten Kontakt beantragen). Wir behalten uns das Recht vor, Kommentare zu entfernen, die gegen die Regeln der Website verstoßen, etwa Spam oder rechtswidrige bzw. beleidigende Inhalte.</li>
<li><strong>Nutzungsdaten:</strong> entsprechend der Speicherdauer der verwendeten Cookies (siehe Cookie-Richtlinie).</li>
<li><strong>Steuerdaten:</strong> für die Dauer der nach geltendem Steuerrecht vorgeschriebenen Fristen.</li>
</ul>

<h2>5. Empfänger und Kategorien von Auftragsverarbeitern</h2>
<p>Wir verkaufen oder vermieten deine personenbezogenen Daten nicht. Wir können deine Daten an die folgenden Kategorien von Empfängern weitergeben, soweit dies für die genannten Zwecke erforderlich ist:</p>
<ul>
<li><strong>Webhosting-Anbieter:</strong> für die Speicherung und Bereitstellung der Website.</li>
<li><strong>E-Mail-Dienstleister:</strong> für den Versand von Mitteilungen.</li>
<li><strong>Webanalyse-Tools:</strong> für die statistische Auswertung der Website-Nutzung (nach Möglichkeit mit anonymisierten Daten).</li>
<!-- advertising-privacy-start -->
<li><strong>Werbenetzwerke (Google AdSense/DoubleClick):</strong> für die Verwaltung und Personalisierung der auf der Website angezeigten Anzeigen. Google kann über Cookies Nutzungsdaten erheben, um interessenbezogene Werbung auszuspielen. Siehe die <a href="https://policies.google.com/privacy" target="_blank" rel="noopener">Datenschutzerklärung von Google</a>.</li>
<!-- advertising-privacy-end -->
<li><strong>Behörden:</strong> sofern eine gesetzliche Verpflichtung besteht.</li>
</ul>

<h2>6. Internationale Datenübermittlungen</h2>
<p>Einige der genannten Anbieter können ihren Sitz außerhalb des Europäischen Wirtschaftsraums (EWR) haben. In diesen Fällen stellen wir sicher, dass solche Übermittlungen mit geeigneten Garantien erfolgen, etwa auf Grundlage von der Europäischen Kommission genehmigter Standardvertragsklauseln oder von Angemessenheitsbeschlüssen.</p>

<h2>7. Datensicherheit</h2>
<p>Wir treffen geeignete technische und organisatorische Sicherheitsmaßnahmen, um deine personenbezogenen Daten vor unbefugtem Zugriff, Veränderung, Offenlegung sowie vor unbeabsichtigter oder unrechtmäßiger Vernichtung zu schützen. Kein System ist jedoch vollkommen sicher, und wir können keine absolute Sicherheit der Daten garantieren.</p>

<h2>8. Deine Rechte</h2>
<p>Nach der DSGVO und den geltenden Vorschriften hast du das Recht auf:</p>
<ul>
<li><strong>Auskunft:</strong> eine Bestätigung darüber zu erhalten, ob deine Daten verarbeitet werden, und Zugang zu ihnen zu erhalten.</li>
<li><strong>Berichtigung:</strong> die Korrektur unrichtiger oder unvollständiger Daten zu verlangen.</li>
<li><strong>Löschung:</strong> die Löschung deiner Daten zu verlangen („Recht auf Vergessenwerden“), wenn sie nicht mehr erforderlich sind.</li>
<li><strong>Einschränkung:</strong> unter bestimmten Umständen die Einschränkung der Verarbeitung zu verlangen.</li>
<li><strong>Widerspruch:</strong> der Verarbeitung auf Grundlage berechtigter Interessen zu widersprechen.</li>
<li><strong>Datenübertragbarkeit:</strong> deine Daten in einem strukturierten, gängigen Format zu erhalten.</li>
<li><strong>Widerruf der Einwilligung:</strong> Beruht die Verarbeitung auf deiner Einwilligung, kannst du sie jederzeit widerrufen, ohne dass die Rechtmäßigkeit der bis dahin erfolgten Verarbeitung berührt wird.</li>
<li><strong>Beschwerde:</strong> eine Beschwerde bei der zuständigen Aufsichtsbehörde einzureichen: {{supervisory_authority}}.</li>
</ul>
<p>Um eines dieser Rechte auszuüben, wende dich an uns unter <a href="mailto:{{legal_email}}">{{legal_email}}</a> und gib an, welches Recht du ausüben möchtest. Nur wenn wir begründete Zweifel an deiner Identität haben, bitten wir dich um zusätzliche Angaben, um sie zu bestätigen.</p>

<h2>9. Änderungen dieser Erklärung</h2>
<p>Wir behalten uns das Recht vor, diese Datenschutzerklärung jederzeit zu ändern. Änderungen treten mit ihrer Veröffentlichung auf dieser Website in Kraft. Wir empfehlen dir, diese Seite regelmäßig zu besuchen.</p>

<p><em>Letzte Aktualisierung: {{last_updated}}</em></p>
HTML
            ],
        ];
