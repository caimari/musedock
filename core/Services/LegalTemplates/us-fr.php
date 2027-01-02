<?php
// Textes juridiques US en français, traduits de SharedUsLegalPagesService (anglais).
// Mêmes sections, marques <!-- … --> et {{placeholders}}. Clé = profil ; un profil absent s'affiche en anglais.
return ['editorial' => [
    'aviso-legal' => ['title' => 'Mentions légales', 'content' => <<<'HTML'
<h2>1. Exploitant du site</h2>
<p><strong>{{site_name}}</strong> est exploité par :</p>
<ul>
<li><strong>Dénomination sociale :</strong> {{legal_name}}</li>
<li><strong>Lieu de constitution de la société :</strong> {{us_state}}, États-Unis</li>
<li><strong>Enregistrement dans l’État :</strong> {{legal_registry_data}}</li>
<li><strong>Adresse :</strong> {{legal_address}}</li>
<li><strong>Contact :</strong> <a href="mailto:{{legal_email}}">{{legal_email}}</a></li>
</ul>
<h2>2. À propos de ce site</h2>
<p>Ce site publie des contenus éditoriaux. Les opinions signées appartiennent à leurs auteurs. La publicité et les contenus sponsorisés doivent être clairement identifiés.</p>
<h2>3. Propriété intellectuelle</h2>
<p>Les textes, images, films, musiques, logos et le design du site appartiennent à {{legal_name}} ou à leurs titulaires de droits respectifs. L’accès au site ne transfère aucun droit de propriété et n’autorise pas la reproduction ni la diffusion de contenus protégés, sauf dans les cas permis par la loi ou par le titulaire des droits.</p>
<h2>4. Informations du site et liens vers des tiers</h2>
<p>Nous nous efforçons de maintenir des informations exactes et à jour. La disponibilité et les contenus peuvent changer. Les sites liés sont exploités par leurs propres fournisseurs et ont leurs propres conditions et pratiques en matière de confidentialité.</p>
<h2>5. Droit applicable</h2>
<p>Les présentes mentions sont régies par les lois applicables de {{us_state}} et par le droit fédéral des États-Unis. Cela n’exclut pas les droits impératifs des consommateurs ou en matière de protection des données dont vous bénéficiez.</p>
<h2>6. Contact</h2>
<p>Pour toute question sur l’exploitant ou sur les présentes mentions, écrivez à <a href="mailto:{{legal_email}}">{{legal_email}}</a>. Les informations sur les données personnelles figurent dans notre <a href="/privacy">Politique de confidentialité</a>.</p>
<p><em>Dernière mise à jour : {{last_updated}}</em></p>
HTML],
    'terms-and-conditions' => ['title' => 'Conditions d’utilisation', 'content' => <<<'HTML'
<h2>1. Objet</h2>
<p>Les présentes conditions régissent l’utilisation de <strong>{{site_name}}</strong>, exploité par {{legal_name}}{{legal_address_parenthetical}}. Ce site publie des contenus éditoriaux. Les opinions signées appartiennent à leurs auteurs. La publicité et les contenus sponsorisés doivent être clairement identifiés.</p>
<h2>2. Utilisation responsable</h2>
<p>N’utilisez pas le site à des fins illicites, ne portez pas atteinte aux droits d’autrui, ne transmettez pas d’informations trompeuses, ne tentez pas d’accès non autorisé et ne perturbez pas le service. Les liens et les courtes citations doivent respecter les règles applicables en matière de droit d’auteur.</p>
<h2>3. Contenus et propositions</h2>
<p>L’envoi d’une proposition ou d’un contenu ne garantit pas sa publication et ne transfère pas les droits d’auteur. Toute autorisation de publication doit respecter les conditions éditoriales convenues. Vous devez détenir les droits nécessaires sur les contenus que vous envoyez.</p>
<!-- registration-start -->
<h2>Comptes</h2>
<p>Lorsque la création d’un compte est possible, fournissez des informations exactes et protégez vos identifiants. La procédure d’inscription indique la plateforme de comptes utilisée et les conditions applicables. Nous pouvons limiter les usages abusifs conformément à ces conditions et au droit applicable.</p>
<!-- registration-end -->
<!-- paid-services-start -->
<h2>Achats et inscriptions payantes</h2>
<p>Le prix, la devise, l’étendue du service et les conditions d’annulation ou de remboursement applicables doivent être disponibles avant le paiement. Les conditions particulières acceptées pour l’achat ou l’inscription régissent cette opération. Les présentes conditions générales du site ne modifient ni les tarifs publiés, ni les règlements de participation, ni les contrats existants.</p>
<!-- paid-services-end -->
<h2>4. Données personnelles et cookies</h2>
<p>Consultez notre <a href="/privacy">Politique de confidentialité</a> et notre <a href="/cookie-policy">Politique de cookies</a> pour en savoir plus sur le traitement des données et sur vos choix.</p>
<h2>5. Disponibilité et responsabilité</h2>
<p>Nous pouvons entretenir, mettre à jour ou interrompre temporairement le site. Aucune disposition des présentes conditions n’exclut une responsabilité qui ne peut légalement être exclue ni ne limite vos droits impératifs de consommateur. Les engagements propres à un service restent régis par le contrat applicable.</p>
<h2>6. Droit applicable</h2>
<p>Les présentes conditions du site sont régies par les lois applicables de {{us_state}} et par le droit fédéral des États-Unis, sans vous priver des droits impératifs ni de l’accès aux tribunaux prévus par le droit applicable.</p>
<h2>7. Modifications et contact</h2>
<p>Les mises à jour des présentes conditions seront publiées sur cette page. Elles ne modifient pas rétroactivement une inscription acceptée ni un contrat de service. Questions : <a href="mailto:{{legal_email}}">{{legal_email}}</a>.</p>
<p><em>Dernière mise à jour : {{last_updated}}</em></p>
HTML],
    'privacy' => ['title' => 'Politique de confidentialité', 'content' => <<<'HTML'
<p><strong>Site :</strong> {{site_name}}. <strong>Responsable du traitement :</strong> {{legal_name}}, {{us_state}}, États-Unis. <strong>Adresse :</strong> {{legal_address}}. <strong>Contact pour la confidentialité :</strong> <a href="mailto:{{legal_email}}">{{legal_email}}</a>.</p>
<h2>1. Informations que nous traitons</h2>
<ul>
<li><strong>Messages et formulaires :</strong> le nom, l’adresse e-mail, le message, les pièces jointes et les autres informations que vous choisissez de nous envoyer. Si vous envoyez une proposition, nous utilisons les informations nécessaires pour l’examiner et y répondre.</li>
<li><strong>Informations techniques :</strong> l’adresse IP, les informations sur le navigateur et l’appareil, les pages demandées, les dates et les journaux de sécurité nécessaires pour exploiter et protéger le site.</li>
<li><strong>Fonctions facultatives :</strong> lorsqu’elles sont disponibles et utilisées, les abonnements à la newsletter, les commentaires ou d’autres envois, ainsi que les informations nécessaires pour les gérer et enregistrer vos préférences.</li>

<!-- registration-start -->
<li><strong>Comptes :</strong> les informations de compte et de profil que vous fournissez, l’authentification et l’activité du service nécessaires pour gérer votre accès.</li>
<!-- registration-end -->
<!-- paid-services-start -->
<li><strong>Opérations :</strong> la commande ou l’inscription, les informations de facturation, le montant, la référence et l’état du paiement nécessaires pour fournir le service et conserver les justificatifs obligatoires. Les paiements sont traités par le prestataire indiqué au moment du règlement, selon sa propre politique de confidentialité.</li>
<!-- paid-services-end -->
</ul>
<h2>2. Finalités et choix</h2>
<p>Nous utilisons ces informations pour répondre aux demandes, fournir les services que vous sollicitez, examiner les propositions ou les inscriptions, gérer les abonnements facultatifs, assurer la sécurité du site et respecter les obligations légales applicables. Les abonnements promotionnels et les cookies facultatifs sont gérés au moyen des choix qui vous sont présentés ; ils ne sont pas nécessaires pour simplement nous contacter.</p>
<!-- eu-start -->
<p>Lorsque le droit de la protection des données de l’UE ou du Royaume-Uni s’applique, les bases légales sont le consentement pour les cookies et abonnements facultatifs ; les mesures précontractuelles prises à votre demande et l’exécution d’un contrat ; les intérêts légitimes, comme la sécurité et la réponse aux demandes ; et les obligations légales applicables. Vous pouvez retirer votre consentement sans que cela affecte les traitements licites antérieurs.</p>
<!-- eu-end -->
<h2>3. Prestataires et communication des données</h2>
<p>Les informations sont traitées par les prestataires nécessaires au fonctionnement du site et du service demandé, par exemple pour l’hébergement, la sécurité, l’e-mail et, le cas échéant, les plateformes d’inscription et de paiement. Nous pouvons communiquer des informations lorsque la loi l’exige ou lorsque cela est nécessaire à la protection de droits. Un simple lien vers un tiers ne vous inscrit pas auprès de ce prestataire.</p>
<!-- advertising-privacy-start -->
<p>Lorsque de la publicité est affichée, des prestataires publicitaires comme Google peuvent recevoir des informations de navigation et sur l’appareil au moyen de technologies publicitaires facultatives. Consultez les <a href="https://policies.google.com/technologies/ads" target="_blank" rel="noopener noreferrer">informations de Google sur la publicité</a> et les choix disponibles dans Paramètres des cookies.</p>
<!-- advertising-privacy-end -->
<h2>4. Lieu de traitement et conservation</h2>
<p>Les informations peuvent être traitées aux États-Unis, dans l’Union européenne et dans les pays où nos prestataires exercent leur activité. Les traitements internationaux restent soumis aux exigences applicables en matière de protection des données. Nous conservons les informations pour la finalité pour laquelle elles ont été collectées et pour répondre aux exigences applicables en matière de comptabilité, de sécurité ou de réclamations ; la durée dépend du type d’information. Vous pouvez demander leur suppression, sous réserve des données dont la loi impose la conservation.</p>
<h2>5. Vos droits et contact</h2>
<p>Écrivez à <a href="mailto:{{legal_email}}">{{legal_email}}</a> pour toute question sur vos informations ou pour demander leur accès, leur rectification ou leur suppression. Selon le droit applicable, vous pouvez aussi avoir le droit de vous opposer au traitement, d’en demander la limitation, d’obtenir une copie portable ou de refuser certains usages publicitaires. Nous pouvons demander des informations proportionnées pour vérifier votre identité et répondrons dans le délai légal applicable. Nous ne vous désavantagerons pas pour avoir exercé des droits protégés.</p>
<!-- eu-start -->
<p>Lorsque le droit de la protection des données de l’UE ou du Royaume-Uni s’applique, vous pouvez également introduire une réclamation auprès de l’autorité de protection des données compétente.</p>
<!-- eu-end -->
<h2>6. Cookies et signaux du navigateur</h2>
<p>Notre <a href="/cookie-policy">Politique de cookies</a> explique le stockage dans le navigateur et la mesure d’audience facultative. Vous pouvez revoir ou retirer vos choix concernant les cookies facultatifs dans Paramètres des cookies. Actuellement, ce site ne modifie pas ses paramètres de cookies en réponse au signal Do Not Track du navigateur.</p>
<h2>7. Mineurs</h2>
<p>Le site ne s’adresse pas aux enfants de moins de 13 ans. Si vous pensez qu’un enfant a fourni des informations sans l’autorisation nécessaire, contactez-nous afin que nous puissions examiner la situation et y remédier. Les conditions d’âge ou d’autorisation parentale propres à une activité figurent dans son règlement.</p>
<h2>8. Sécurité et mises à jour</h2>
<p>Nous utilisons des contrôles d’accès et d’autres mesures techniques et organisationnelles adaptées au service. Aucun moyen de transmission ou de stockage n’est totalement exempt de risques. Les mises à jour de cette politique seront publiées sur cette page.</p>
<p><em>Dernière mise à jour : {{last_updated}}</em></p>
HTML],
    'cookie-policy' => ['title' => 'Politique de cookies', 'content' => <<<'HTML'
<h2>1. Exploitant et finalité</h2>
<p>{{legal_name}} exploite <strong>{{site_name}}</strong>. Les cookies et autres stockages similaires du navigateur permettent au site de fonctionner, mémorisent vos préférences et, s’ils sont activés et acceptés, mesurent l’utilisation ou servent à la publicité. Contact : <a href="mailto:{{legal_email}}">{{legal_email}}</a>.</p>
<h2>2. Stockage nécessaire</h2>
<p>Le stockage nécessaire sert au service demandé, à la sécurité et à vos préférences. Sa présence dépend des pages et des fonctions que vous utilisez.</p>
<ul>
<li><code>PHPSESSID</code> : session du serveur, normalement pour la durée de la session.</li>
<li><code>lang</code> : langue choisie, jusqu’à un an ; <code>locale</code> : préférence de langue, jusqu’à 30 jours.</li>
<li><code>musedock_cookies_accepted</code> et <code>musedock_cookie_*</code> : choix en matière de cookies, jusqu’à un an.</li>
<li><code>cookie_consent_preferences</code> et <code>cookie_consent_given</code> : choix en matière de cookies dans le stockage local, jusqu’à ce que vous les modifiiez ou effaciez les données du navigateur.</li>
</ul>
<!-- analytics-cookies-start -->
<h2>3. Mesure d’audience facultative</h2>
<p>L’outil de mesure de MuseDock enregistre les pages visitées, la provenance, les informations sur l’appareil et le navigateur et l’activité de la visite. La mesure d’audience facultative est activée au moyen des commandes de consentement aux cookies du site.</p>
<ul>
<li><code>musedock_visitor</code> et <code>musedock_visitor_returning</code> : identifiants du navigateur et des visites répétées, jusqu’à un an.</li>
<li><code>musedock_session</code>, <code>musedock_session_start</code> et <code>musedock_bounce</code> : informations de session et d’interaction dans le stockage de session, pour la durée de la session de l’onglet.</li>
<li><code>_musedock_vid</code> : identifiant de visiteur côté serveur, lorsqu’il est utilisé, jusqu’à deux ans.</li>
</ul>
<p>Il s’agit d’identifiants de mesure d’audience internes. L’utilisation de l’outil de MuseDock n’implique pas de cookies de Google Analytics.</p>
<!-- analytics-cookies-end -->
<!-- no-analytics-notice-start -->
<h2>3. Mesure d’audience</h2>
<p>Les cookies facultatifs de mesure d’audience ne sont pas activés dans la configuration actuelle du site. Les journaux techniques du serveur utilisés pour l’exploitation et la sécurité sont distincts de ces cookies facultatifs.</p>
<!-- no-analytics-notice-end -->
<!-- advertising-cookies-start -->
<h2>4. Publicité et tiers</h2>
<p>Les services publicitaires peuvent utiliser un stockage tiers facultatif pour mesurer ou personnaliser les annonces lorsque vous autorisez cette catégorie. Pour la publicité de Google, consultez les <a href="https://policies.google.com/technologies/cookies" target="_blank" rel="noopener noreferrer">informations de Google sur les cookies</a>. Les noms et les durées de conservation des tiers dépendent du prestataire et de vos choix.</p>
<!-- advertising-cookies-end -->
<h2>5. Gérer vos choix</h2>
<p>Vous pouvez accepter ou refuser les cookies facultatifs dans le bandeau de cookies et modifier ou retirer votre choix dans Paramètres des cookies, en bas de page. Vous pouvez aussi supprimer les cookies et le stockage de session dans les réglages de votre navigateur. Le blocage du stockage nécessaire peut affecter les fonctions que vous demandez. Les contenus intégrés et les plateformes externes de comptes ou de paiement ont leurs propres avis.</p>
<p>Pour en savoir plus sur les données personnelles et vos droits, consultez notre <a href="/privacy">Politique de confidentialité</a>.</p>
<p><em>Dernière mise à jour : {{last_updated}}</em></p>
HTML],
]];
