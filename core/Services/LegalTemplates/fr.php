<?php
// Modèles juridiques UE en français (traduits de la version espagnole)
return [
            'cookie-policy' => [
                'title' => 'Politique de cookies',
                'content' => <<<'HTML'
<h2>1. Responsable de l'utilisation des cookies</h2>
<p>Le responsable de l'utilisation des cookies sur ce site web est <strong>{{legal_name}}</strong>, titulaire de <strong>{{site_name}}</strong>. Pour plus d'informations, consultez nos <a href="/aviso-legal">Mentions légales</a> et notre <a href="/privacy">Politique de confidentialité</a>.</p>

<h2>2. Qu'est-ce qu'un cookie ?</h2>
<p>Les cookies sont de petits fichiers texte que les sites web enregistrent sur votre appareil (ordinateur, tablette ou téléphone mobile) lorsque vous les consultez. Ils permettent au site web de mémoriser vos actions et vos préférences pendant une certaine durée.</p>

<h2>3. Base légale de l'utilisation des cookies</h2>
<p>Les cookies strictement nécessaires sont déposés sur la base de l'intérêt légitime du responsable ou de la nécessité de fournir le service demandé par l'utilisateur (art. 6.1.f RGPD). Ils ne nécessitent pas de consentement préalable.</p>
<!-- analytics-cookies-start -->
<p>Les cookies de mesure d'audience et les cookies tiers nécessitent le consentement préalable et éclairé de l'utilisateur (art. 6.1.a RGPD, art. 22.2 LSSI-CE, loi espagnole sur les services de la société de l'information). Ce consentement est recueilli au moyen du bandeau de cookies affiché lors de la première visite sur le site web.</p>
<!-- analytics-cookies-end -->

<h2>4. Cookies que nous utilisons</h2>

<h3>Cookies techniques (strictement nécessaires)</h3>
<p>Ces cookies sont indispensables au fonctionnement du site web. Ils ne nécessitent pas de consentement et ne peuvent pas être désactivés.</p>
<table>
<thead>
<tr><th>Cookie</th><th>Émetteur</th><th>Finalité</th><th>Durée</th></tr>
</thead>
<tbody>
<tr><td><code>PHPSESSID</code></td><td>Propre</td><td>Identifiant de session du serveur. Nécessaire pour maintenir la session de l'utilisateur.</td><td>Session</td></tr>
<tr><td><code>musedock_lang</code></td><td>Propre</td><td>Enregistre la langue choisie par l'utilisateur.</td><td>1 an</td></tr>
<tr><td><code>musedock_cookies_accepted</code></td><td>Propre</td><td>Enregistre si l'utilisateur a interagi avec le bandeau de cookies.</td><td>1 an</td></tr>
<tr><td><code>musedock_cookie_analytics</code></td><td>Propre</td><td>Enregistre le choix de l'utilisateur concernant les cookies de mesure d'audience.</td><td>1 an</td></tr>
</tbody>
</table>

<!-- analytics-cookies-start -->
<h3>Cookies de mesure d'audience (soumis à consentement)</h3>
<p>Ces cookies permettent de reconnaître et de compter les visiteurs et d'analyser leur navigation sur le site web. Ils ne sont déposés que si l'utilisateur les accepte expressément au moyen du bandeau de consentement.</p>
<table>
<thead>
<tr><th>Cookie</th><th>Émetteur</th><th>Finalité</th><th>Durée</th></tr>
</thead>
<tbody>
<tr><td><code>_ga</code></td><td>Google (tiers)</td><td>Distingue les utilisateurs uniques au moyen d'un identifiant aléatoire.</td><td>2 ans</td></tr>
<tr><td><code>_ga_*</code></td><td>Google (tiers)</td><td>Enregistre l'état de la session dans Google Analytics.</td><td>2 ans</td></tr>
<tr><td><code>_gid</code></td><td>Google (tiers)</td><td>Distingue les utilisateurs et limite le taux de requêtes.</td><td>24 heures</td></tr>
</tbody>
</table>
<p>Les cookies de Google Analytics peuvent entraîner des transferts internationaux de données vers des serveurs de Google LLC (États-Unis), encadrés par les clauses contractuelles types de la Commission européenne. Pour plus d'informations : <a href="https://policies.google.com/privacy" target="_blank" rel="noopener">Règles de confidentialité de Google</a>.</p>
<!-- analytics-cookies-end -->

<!-- no-analytics-notice-start -->
<h3>Cookies de mesure d'audience</h3>
<p>Ce site web <strong>n'utilise actuellement aucun cookie de mesure d'audience ni aucun cookie tiers</strong>. Les statistiques d'utilisation sont obtenues par l'analyse des journaux du serveur, sans déposer de cookies supplémentaires dans le navigateur de l'utilisateur.</p>
<p>Si des cookies de mesure d'audience ou de performance devaient être activés à l'avenir, l'utilisateur en serait informé et son consentement préalable serait recueilli avant leur dépôt. La présente politique serait mise à jour en conséquence.</p>
<!-- no-analytics-notice-end -->

<!-- advertising-cookies-start -->
<h3>Cookies publicitaires (soumis à consentement)</h3>
<p>Ce site web utilise des services publicitaires de tiers susceptibles de déposer des cookies sur votre appareil afin d'afficher des annonces pertinentes en fonction de vos centres d'intérêt et de vos visites précédentes sur ce site et sur d'autres sites web. Ils ne sont déposés que si vous acceptez les cookies non essentiels au moyen du bandeau de consentement.</p>
<table>
<thead>
<tr><th>Cookie</th><th>Émetteur</th><th>Finalité</th><th>Durée</th></tr>
</thead>
<tbody>
<tr><td><code>__gads</code></td><td>Google (tiers)</td><td>Mesure les interactions avec les annonces du site web et évite que les mêmes annonces soient affichées de manière répétée.</td><td>13 mois</td></tr>
<tr><td><code>__gpi</code></td><td>Google (tiers)</td><td>Enregistre des informations permettant d'afficher des annonces personnalisées.</td><td>13 mois</td></tr>
<tr><td><code>IDE</code></td><td>Google DoubleClick (tiers)</td><td>Utilisé pour afficher des annonces personnalisées et mesurer l'efficacité des campagnes publicitaires.</td><td>13 mois</td></tr>
<tr><td><code>test_cookie</code></td><td>Google DoubleClick (tiers)</td><td>Vérifie si le navigateur de l'utilisateur accepte les cookies.</td><td>15 minutes</td></tr>
</tbody>
</table>
<p>Les cookies publicitaires de Google peuvent entraîner des transferts internationaux de données vers des serveurs de Google LLC (États-Unis), encadrés par les clauses contractuelles types de la Commission européenne. Pour plus d'informations : <a href="https://policies.google.com/technologies/ads" target="_blank" rel="noopener">Comment Google utilise les cookies dans la publicité</a>.</p>
<p>Vous pouvez refuser la publicité personnalisée en consultant les <a href="https://adssettings.google.com/" target="_blank" rel="noopener">Paramètres des annonces Google</a> ou le site <a href="https://optout.aboutads.info/" target="_blank" rel="noopener">Your Online Choices</a>.</p>
<!-- advertising-cookies-end -->

<h2>5. Comment gérer les cookies ?</h2>
<p>Vous pouvez gérer vos préférences en matière de cookies à tout moment :</p>
<ul>
<li><strong>Depuis ce site web :</strong> cliquez sur « Paramètres des cookies » en bas de page pour consulter et modifier vos préférences.</li>
<li><strong>Depuis votre navigateur :</strong> vous pouvez le configurer pour refuser les cookies, supprimer ceux déjà enregistrés ou être averti avant leur dépôt.</li>
</ul>
<!-- analytics-cookies-start -->
<p>Vous pouvez retirer votre consentement aux cookies non essentiels à tout moment, aussi facilement que vous l'avez donné. Le retrait du consentement ne compromet pas la licéité du traitement effectué avant ce retrait.</p>
<!-- analytics-cookies-end -->
<p>Veuillez noter que la suppression des cookies techniques peut nuire au bon fonctionnement du site web.</p>

<h2>6. Contact</h2>
<p>Pour toute question concernant la présente politique de cookies :</p>
<ul>
<li>E-mail : <a href="mailto:{{legal_email}}">{{legal_email}}</a></li>
</ul>

<p><em>Dernière mise à jour : {{last_updated}}</em></p>
HTML
            ],

            'terms-and-conditions' => [
                'title' => "Conditions générales d'utilisation",
                'content' => <<<'HTML'
<style>.legal-autonumber{counter-reset:legal-section}.legal-autonumber>h2::before{counter-increment:legal-section;content:counter(legal-section) ". "}</style>
<div class="legal-autonumber">
<p>Les présentes Conditions générales d'utilisation régissent l'accès au site web <strong>{{site_name}}</strong>, dont <strong>{{legal_name}}</strong> est titulaire, ainsi que son utilisation. En accédant à ce site web et en l'utilisant, l'utilisateur accepte d'être lié par les présentes conditions. Si vous n'êtes pas d'accord, nous vous prions de ne pas utiliser le site.</p>
<p>Pour toute information sur le traitement des données personnelles, consultez notre <a href="/privacy">Politique de confidentialité</a>. Pour les informations d'identification du titulaire, consultez les <a href="/aviso-legal">Mentions légales</a>.</p>

<h2>Utilisation du site web</h2>
<p>L'utilisateur s'engage à utiliser le site web conformément à la loi, aux présentes Conditions générales d'utilisation et aux bonnes pratiques généralement admises sur Internet. Il est interdit de :</p>
<ul>
<li>Utiliser le site web à des fins illicites ou contraires à l'ordre public.</li>
<li>Tenter d'accéder sans autorisation à des zones restreintes du site web.</li>
<li>Introduire des virus, des logiciels malveillants ou tout autre code malveillant.</li>
<li>Mener des activités susceptibles d'endommager, de surcharger ou d'empêcher le fonctionnement normal du site web.</li>
<li>Publier des commentaires au contenu illicite, diffamatoire, offensant, du spam ou des contenus portant atteinte aux droits de tiers.</li>
</ul>

<h2>Propriété intellectuelle et industrielle</h2>
<p>Les droits de propriété intellectuelle et industrielle sur les contenus de ce site web appartiennent à <strong>{{legal_name}}</strong> ou à leurs titulaires légitimes, comme indiqué dans les <a href="/aviso-legal">Mentions légales</a>. Toute reproduction, distribution ou transformation de ces contenus est interdite sans autorisation expresse.</p>

<!-- registration-start -->
<h2>Inscription des utilisateurs et comptes</h2>

<h3>Création de compte</h3>
<p>L'accès à certaines fonctionnalités du site web peut nécessiter la création d'un compte utilisateur. L'utilisateur s'engage à :</p>
<ul>
<li>Fournir des informations exactes, à jour et complètes lors de l'inscription.</li>
<li>Préserver la confidentialité de ses identifiants de connexion.</li>
<li>Signaler immédiatement toute utilisation non autorisée de son compte.</li>
</ul>

<h3>Utilisation acceptable</h3>
<p>L'utilisateur est responsable de toute activité réalisée depuis son compte. Il est interdit de :</p>
<ul>
<li>Créer des comptes avec de fausses informations ou en usurpant l'identité de tiers.</li>
<li>Partager ses identifiants de connexion avec des tiers.</li>
<li>Utiliser le compte pour diffuser des contenus illégaux, offensants ou portant atteinte aux droits de tiers.</li>
</ul>

<h3>Suspension et résiliation</h3>
<p><strong>{{legal_name}}</strong> se réserve le droit de suspendre ou de résilier les comptes des utilisateurs qui ne respectent pas les présentes conditions, après notification préalable sauf en cas d'urgence ou de manquement grave. L'utilisateur peut demander la clôture de son compte à tout moment en nous contactant.</p>
<!-- registration-end -->

<!-- paid-services-start -->
<h2>Conditions de vente</h2>

<h3>Prix et facturation</h3>
<p>Les prix des services ou produits proposés sont indiqués sur le site web et incluent les taxes applicables, sauf indication contraire. <strong>{{legal_name}}</strong> se réserve le droit de modifier ses prix à tout moment, sans que cela n'affecte les commandes déjà confirmées.</p>

<h3>Processus d'achat</h3>
<p>La souscription aux services est formalisée par l'acceptation de la commande par l'utilisateur et la confirmation du paiement. Un justificatif d'achat est envoyé à l'adresse e-mail fournie.</p>

<h3>Politique de remboursement</h3>
<p>Les remboursements sont traités conformément à la réglementation applicable. Pour les services numériques, l'utilisateur accepte qu'une fois l'exécution du service commencée avec son consentement exprès, il puisse perdre son droit de rétractation.</p>

<h3>Droit de rétractation</h3>
<p>Conformément à la réglementation européenne en matière de protection des consommateurs, l'utilisateur ayant la qualité de consommateur dispose d'un délai de 14 jours calendaires à compter de la souscription pour exercer son droit de rétractation, sans avoir à se justifier. En particulier, conformément à l'article 103.m) du décret législatif royal espagnol 1/2007 (Real Decreto Legislativo 1/2007), le droit de rétractation ne s'applique pas à la fourniture d'un contenu numérique non fourni sur un support matériel lorsque l'exécution a commencé avec l'accord préalable et exprès du consommateur, celui-ci ayant reconnu qu'il perdait ainsi son droit de rétractation. Pour exercer ce droit dans les cas où il s'applique, contactez-nous à l'adresse <a href="mailto:{{legal_email}}">{{legal_email}}</a>.</p>
<!-- paid-services-end -->

<h2>Liens vers des sites tiers</h2>
<p>Ce site web peut contenir des liens vers des sites tiers. <strong>{{legal_name}}</strong> ne contrôle pas ces sites et n'est pas responsable de leurs contenus ni de leurs politiques de confidentialité. Pour plus de détails, consultez les <a href="/aviso-legal">Mentions légales</a>.</p>

<h2>Limitation de responsabilité</h2>
<p><strong>{{legal_name}}</strong> ne garantit ni la disponibilité ininterrompue du site web ni l'absence d'erreurs dans ses contenus. L'utilisation des informations et des documents publiés relève de la seule responsabilité de l'utilisateur. <strong>{{legal_name}}</strong> ne saurait en aucun cas être tenu responsable des dommages indirects, accessoires ou consécutifs résultant de l'utilisation du site web.</p>

<h2>Modifications</h2>
<p>Nous nous réservons le droit de modifier les présentes Conditions générales d'utilisation à tout moment. Les modifications prennent effet dès leur publication sur le site web. La poursuite de l'utilisation du site après la publication des modifications vaut acceptation des nouvelles conditions.</p>

<h2>Droit applicable et juridiction compétente</h2>
<p>Les présentes Conditions générales d'utilisation sont régies par le droit espagnol. Pour le règlement de tout litige, les parties se soumettent aux juridictions compétentes conformément à la loi, sans préjudice des dispositions de la réglementation applicable en matière de protection des consommateurs et des utilisateurs.</p>

<h2>Contact</h2>
<p>Pour toute question relative aux présentes conditions :</p>
<ul>
<li>E-mail : <a href="mailto:{{legal_email}}">{{legal_email}}</a></li>
</ul>
</div>

<p><em>Dernière mise à jour : {{last_updated}}</em></p>
HTML
            ],

            'aviso-legal' => [
                'title' => 'Mentions légales',
                'content' => <<<'HTML'
<h2>1. Informations d'identification</h2>
<p>Conformément à l'article 10 de la Ley 34/2002, du 11 juillet, sur les services de la société de l'information et le commerce électronique (LSSI-CE), les utilisateurs sont informés des données du titulaire de ce site web :</p>
<ul>
<li><strong>Dénomination :</strong> {{legal_name}}</li>
<li><strong>NIF/CIF :</strong> {{legal_nif}}</li>
<li><strong>Adresse :</strong> {{legal_address}}</li>
<li><strong>E-mail :</strong> <a href="mailto:{{legal_email}}">{{legal_email}}</a></li>
<li><strong>Inscrite au :</strong> {{legal_registry_data}}</li>
</ul>

<h2>2. Objet et champ d'application</h2>
<p>Les présentes Mentions légales régissent l'accès au site web <strong>{{site_name}}</strong> et son utilisation. L'accès au site web implique l'acceptation pleine et sans réserve des présentes conditions.</p>

<h2>3. Propriété intellectuelle et industrielle</h2>
<p>L'ensemble des contenus du site web (textes, images, design, code source, logos, marques, etc.) est la propriété de <strong>{{legal_name}}</strong> ou de leurs titulaires légitimes et est protégé par la législation en vigueur en matière de propriété intellectuelle et industrielle.</p>
<p>Toute reproduction, distribution, communication au public ou transformation de ces contenus est interdite sans l'autorisation expresse du titulaire.</p>

<h2>4. Responsabilité</h2>
<p><strong>{{legal_name}}</strong>, titulaire de <strong>{{site_name}}</strong>, décline toute responsabilité quant aux dommages et préjudices pouvant résulter de l'utilisation des contenus du site web, ainsi que de l'indisponibilité ou de l'interruption du service. L'utilisateur est seul responsable de l'usage qu'il fait du site web.</p>

<h2>5. Politique en matière de liens</h2>
<p>Le site web peut contenir des liens vers des sites web tiers. <strong>{{legal_name}}</strong> ne contrôle pas ces sites et n'est pas responsable de leurs contenus. La présence d'un lien n'implique ni approbation ni recommandation du site lié.</p>

<h2>6. Droit applicable et juridiction compétente</h2>
<p>Les présentes conditions sont régies par la législation espagnole en vigueur. Pour le règlement de tout litige découlant de l'accès à ce site web ou de son utilisation, les parties se soumettent aux juridictions compétentes conformément à la loi, sans préjudice des dispositions de la réglementation applicable en matière de protection des consommateurs et des utilisateurs.</p>

<h2>7. Contact</h2>
<p>Pour toute question relative aux présentes Mentions légales, vous pouvez nous contacter à l'adresse suivante :</p>
<ul>
<li>E-mail : <a href="mailto:{{legal_email}}">{{legal_email}}</a></li>
</ul>

<p><em>Dernière mise à jour : {{last_updated}}</em></p>
HTML
            ],

            'privacy' => [
                'title' => 'Politique de confidentialité',
                'content' => <<<'HTML'
<p>La présente Politique de confidentialité a pour objet d'informer l'utilisateur sur le traitement de ses données personnelles effectué par l'intermédiaire du site web <strong>{{site_name}}</strong>.</p>

<h2>1. Responsable du traitement</h2>
<ul>
<li><strong>Responsable :</strong> {{legal_name}}</li>
<li><strong>NIF/CIF :</strong> {{legal_nif}}</li>
<li><strong>Adresse :</strong> {{legal_address}}</li>
<li><strong>E-mail :</strong> <a href="mailto:{{legal_email}}">{{legal_email}}</a></li>
<li><strong>Inscrite au :</strong> {{legal_registry_data}}</li>
</ul>
<p>Pour plus d'informations sur le titulaire, consultez nos <a href="/aviso-legal">Mentions légales</a>.</p>

<h2>2. Données que nous collectons</h2>

<h3>Données fournies par l'utilisateur</h3>
<p>Nous pouvons collecter les données personnelles que vous nous communiquez directement au moyen des formulaires de contact, d'abonnement ou d'inscription :</p>
<ul>
<li>Nom et prénom</li>
<li>Adresse e-mail</li>
<li>Numéro de téléphone (s'il est fourni)</li>
<li>Données des commentaires sur le blog (nom, e-mail, site web facultatif, contenu du commentaire et, de manière automatique, l'adresse IP et le navigateur depuis lesquels il est envoyé)</li>
<li>Toute autre information que vous choisissez de nous communiquer volontairement</li>
</ul>
<p>L'e-mail associé à un commentaire est utilisé uniquement pour le modérer et prévenir le spam (par exemple, pour reconnaître une personne dont des commentaires ont déjà été approuvés). Il n'est pas affiché publiquement et n'est pas utilisé pour vous envoyer des communications, sauf si vous vous abonnez séparément au moyen du formulaire prévu à cet effet et avec votre consentement.</p>

<h3>Données collectées automatiquement</h3>
<p>Lorsque vous naviguez sur ce site web, nous pouvons collecter automatiquement certaines informations techniques :</p>
<ul>
<li>Adresse IP (anonymisée dans la mesure du possible)</li>
<li>Type de navigateur et système d'exploitation</li>
<li>Pages consultées, durée de visite et habitudes de navigation</li>
<li>Données issues des cookies (consultez notre <a href="/cookie-policy">Politique de cookies</a>)</li>
</ul>
<p>Notre serveur enregistre des données de connexion (adresse IP, date/heure, pages demandées, agent utilisateur) à des fins de sécurité et d'analyse statistique interne, sans déposer de cookies supplémentaires dans le navigateur de l'utilisateur.</p>

<h2>3. Finalités et bases légales du traitement</h2>
<p>Nous traitons vos données personnelles pour les finalités suivantes, sur le fondement des bases légales indiquées conformément à l'article 6 du RGPD :</p>
<table>
<thead>
<tr><th>Finalité</th><th>Base légale</th></tr>
</thead>
<tbody>
<tr><td>Répondre aux questions et aux demandes de contact</td><td>Consentement de la personne concernée (art. 6.1.a)</td></tr>
<tr><td>Gestion de la newsletter, si vous vous y abonnez : actualités, appels à candidatures, offres et invitations de festivals, d'événements, de plateformes et de services partenaires (c'est nous qui les envoyons ; nous ne communiquons jamais votre e-mail aux partenaires)</td><td>Consentement de la personne concernée (art. 6.1.a)</td></tr>
<tr><td>Gestion et modération des commentaires sur le blog</td><td>Consentement de la personne concernée (art. 6.1.a) et intérêt légitime à prévenir le spam et les abus (art. 6.1.f)</td></tr>
<tr><td>Analyse de l'utilisation du site web et amélioration du service</td><td>Intérêt légitime du responsable du traitement (art. 6.1.f)</td></tr>
<tr><td>Respect des obligations fiscales et légales</td><td>Obligation légale (art. 6.1.c)</td></tr>
<tr><td>Prévention de la fraude et sécurité du site web</td><td>Intérêt légitime du responsable du traitement (art. 6.1.f)</td></tr>
</tbody>
</table>

<h2>4. Durée de conservation des données</h2>
<p>Les données personnelles sont conservées pendant la durée nécessaire à la réalisation de la finalité pour laquelle elles ont été collectées, puis pendant les délais de prescription légale applicables :</p>
<ul>
<li><strong>Données de contact :</strong> tant que la relation avec l'utilisateur est maintenue ou jusqu'à ce qu'il en demande l'effacement.</li>
<li><strong>Données des commentaires :</strong> tant que le commentaire reste publié ou jusqu'à une demande d'effacement, sauf obligation légale de conservation. Les commentaires, publiés comme en attente, et les données associées (e-mail, adresse IP et navigateur) ne sont pas supprimés, sauf si la personne qui les a rédigés le demande expressément (vous pouvez le demander à tout moment en écrivant à l'adresse de contact indiquée dans la présente politique). Nous nous réservons le droit de retirer les commentaires qui enfreignent les règles du site, tels que le spam ou les contenus illicites ou offensants.</li>
<li><strong>Données de navigation :</strong> selon la durée de vie des cookies utilisés (consultez la Politique de cookies).</li>
<li><strong>Données fiscales :</strong> pendant les délais imposés par la réglementation fiscale applicable.</li>
</ul>

<h2>5. Destinataires et catégories de sous-traitants</h2>
<p>Nous ne vendons ni ne louons vos données personnelles. Nous pouvons partager vos données avec les catégories de destinataires suivantes, dans la mesure nécessaire aux finalités indiquées :</p>
<ul>
<li><strong>Hébergeurs web :</strong> pour le stockage et la mise à disposition du site web.</li>
<li><strong>Prestataires de services de messagerie électronique :</strong> pour l'envoi de communications.</li>
<li><strong>Outils d'analyse web :</strong> pour l'analyse statistique de l'utilisation du site (données anonymisées dans la mesure du possible).</li>
<!-- advertising-privacy-start -->
<li><strong>Régies publicitaires (Google AdSense/DoubleClick) :</strong> pour la gestion et la personnalisation des annonces affichées sur le site web. Google peut collecter des données de navigation au moyen de cookies afin de proposer une publicité basée sur les centres d'intérêt. Consultez les <a href="https://policies.google.com/privacy" target="_blank" rel="noopener">Règles de confidentialité de Google</a>.</li>
<!-- advertising-privacy-end -->
<li><strong>Autorités publiques :</strong> lorsqu'une obligation légale l'impose.</li>
</ul>

<h2>6. Transferts internationaux de données</h2>
<p>Certains des prestataires mentionnés peuvent être situés en dehors de l'Espace économique européen (EEE). Dans ce cas, nous veillons à ce que ces transferts soient effectués avec des garanties appropriées, telles que des clauses contractuelles types approuvées par la Commission européenne ou des décisions d'adéquation.</p>

<h2>7. Sécurité des données</h2>
<p>Nous mettons en œuvre des mesures de sécurité techniques et organisationnelles appropriées pour protéger vos données personnelles contre tout accès non autorisé, toute altération, divulgation ou destruction accidentelle ou illicite. Toutefois, aucun système n'est totalement sûr et nous ne pouvons garantir la sécurité absolue des données.</p>

<h2>8. Vos droits</h2>
<p>Conformément au RGPD et à la réglementation applicable, vous disposez des droits suivants :</p>
<ul>
<li><strong>Accès :</strong> obtenir la confirmation que vos données sont ou ne sont pas traitées et y accéder.</li>
<li><strong>Rectification :</strong> demander la correction de données inexactes ou incomplètes.</li>
<li><strong>Effacement :</strong> demander la suppression de vos données (droit à l'oubli) lorsqu'elles ne sont plus nécessaires.</li>
<li><strong>Limitation :</strong> demander la limitation du traitement dans certaines circonstances.</li>
<li><strong>Opposition :</strong> vous opposer au traitement fondé sur l'intérêt légitime.</li>
<li><strong>Portabilité :</strong> recevoir vos données dans un format structuré et couramment utilisé.</li>
<li><strong>Retrait du consentement :</strong> lorsque le traitement repose sur votre consentement, vous pouvez le retirer à tout moment sans que cela ne compromette la licéité du traitement effectué auparavant.</li>
<li><strong>Réclamation :</strong> introduire une réclamation auprès de l'autorité de contrôle compétente : {{supervisory_authority}}.</li>
</ul>
<p>Pour exercer l'un de ces droits, contactez-nous à l'adresse <a href="mailto:{{legal_email}}">{{legal_email}}</a> en précisant le droit que vous souhaitez exercer. Nous ne vous demanderons des informations complémentaires pour confirmer votre identité que si nous avons des doutes raisonnables à ce sujet.</p>

<h2>9. Modifications de la présente politique</h2>
<p>Nous nous réservons le droit de modifier la présente Politique de confidentialité à tout moment. Les modifications prennent effet dès leur publication sur ce site web. Nous vous recommandons de consulter régulièrement cette page.</p>

<p><em>Dernière mise à jour : {{last_updated}}</em></p>
HTML
            ],
        ];
