<?php
/** Antispam de formularios (SpamGuard): solo funciones puras, sin base de datos ni red. */
require dirname(__DIR__) . '/modules/custom-forms/models/SpamGuard.php';

use CustomForms\Models\SpamGuard as G;

$ok = 0; $bad = 0;
function check(string $n, bool $c): void { global $ok, $bad; echo ($c ? "  ✓ " : "  ✗ ") . $n . "\n"; $c ? $ok++ : $bad++; }

$k = 'clave-de-prueba';
$human = ['name' => 'Laura Pérez', 'email' => 'laura@gmail.com', 'message' => 'Hola, quería información sobre las inscripciones del festival de este año.'];

echo "Sello de tiempo\n";
$t = G::timeToken(1800000000, $k);
check('el sello se lee y da los segundos pasados', G::tokenAge($t, 1800000010, $k) === 10);
check('un sello manipulado no vale', G::tokenAge('1800000000.' . str_repeat('a', 24), 1800000010, $k) === null);
check('con otra clave no vale', G::tokenAge($t, 1800000010, 'otra') === null);
check('vacío = sin sello', G::tokenAge('', 1800000010, $k) === null);

echo "Personas de verdad (no se marcan)\n";
check('mensaje normal con sello de 40 s', !G::evaluate($human, 40)['spam']);
check('mensaje normal sin JavaScript (sin sello)', !G::evaluate($human, null)['spam']);
check('con un enlace a su web y sello', !G::evaluate(['message' => 'Mi corto está en https://vimeo.com/123, ¿lo podéis ver?'] + $human, 30)['spam']);
check('mensaje corto «Hola» no se compara con anteriores', G::messageFingerprint('Hola') === '');
check('segundo envío igual (reintento) no es campaña', !G::evaluate($human, 30, ['same_message_30d' => 1])['spam']);
check('nombre compuesto con espacio no es «pegado»', !G::evaluate(['name' => 'Mary Jane'] + $human, null)['spam']);

echo "Bots (se marcan)\n";
check('«Test» / «Test»', G::evaluate(['name' => 'Test', 'email' => 'a@comcast.net', 'message' => 'Test'], 60)['spam']);
check('enviado en 1 s', G::evaluate($human, 1)['spam']);
check('campo trampa relleno', G::evaluate($human + ['_hp_web' => 'http://x.ru'], 60)['spam']);
check('enlace o «* * *» en el nombre', G::evaluate(['name' => '* * * SCAM SERVICE * * *'] + $human, 60)['spam']);
check('HTML de enlace en el mensaje', G::evaluate(['message' => 'hi <a href="http://x">x</a>'] + $human, 60)['spam']);
check('3 enlaces', G::evaluate(['message' => 'http://a.com http://b.com http://c.com'] + $human, 60)['spam']);
check('correo temporal', G::evaluate(['email' => 'x@merepost.com'] + $human, 60)['spam']);
check('mensaje en cirílico', G::evaluate(['message' => 'Ландшафтный дизайн сада — это не просто насаждение'] + $human, 60)['spam']);
check('4.º envío de la misma IP en 10 min', G::evaluate($human, 60, ['ip_10m' => 3])['spam']);
check('mismo correo 3 veces en 24 h', G::evaluate($human, 60, ['email_24h' => 3])['spam']);
check('campaña: mismo texto ya recibido 2 veces', G::evaluate($human, 60, ['same_message_30d' => 2])['spam']);
check('nombre pegado + sin JavaScript', G::evaluate(['name' => 'RobertBloms', 'message' => 'Hi, I wanted to know your price.'] + $human, null)['spam']);
check('sello caducado (página cacheada sin JS) + 1 enlace', G::evaluate(['message' => 'Look https://telegra.ph/x'] + $human, 99999)['spam']);

echo "Correo con el dominio de la propia web\n";
check('brittney@musedock.com en musedock.com se marca', G::evaluate(['name' => 'Brittney', 'email' => 'brittney@musedock.com', 'message' => 'Hi, looking to improve your posture? Grab it today at 60% OFF.'], 40, [], 'musedock.com')['spam']);
check('dominio padre en un subdominio (x@musedock.com en spainfilmfestival.musedock.com) se marca', G::evaluate(['email' => 'x@musedock.com'] + $human, 40, [], 'spainfilmfestival.musedock.com')['spam']);
check('una persona con otro dominio no se marca', !G::evaluate($human, 40, [], 'musedock.com')['spam']);

echo "Web de origen en el asunto\n";
check('quita www y puerto', G::siteHost('WWW.ibestff.com:443') === 'ibestff.com');
check('host raro = vacío', G::siteHost('evil<script>') === '');
check('añade la web al asunto', G::subjectWithSite('Nuevo contacto desde el footer', 'ibestff.com') === 'Nuevo contacto desde el footer · ibestff.com');
check('no la repite si ya está', G::subjectWithSite('Contacto ibestff.com', 'ibestff.com') === 'Contacto ibestff.com');
check('sin web, asunto igual', G::subjectWithSite('Asunto', '') === 'Asunto');

echo "Huella del mensaje (búsqueda de campañas)\n";
$fp = G::messageFingerprint('Hey! Do you have any use for a freelance writer? I have nearly a decade');
$stored = mb_strtolower(json_encode(['name' => 'H', 'message' => 'Hey! Do you have any use for a freelance writer? I have nearly a decade of experience'], JSON_UNESCAPED_UNICODE));
check('coincide con el JSON guardado', $fp !== '' && str_contains($stored, $fp));
$fpAcc = G::messageFingerprint('Información sobre la convocatoria: ¿cuándo se publican los seleccionados?');
check('con acentos también', str_contains(mb_strtolower(json_encode(['message' => 'Información sobre la convocatoria: ¿cuándo se publican los seleccionados?'], JSON_UNESCAPED_UNICODE)), $fpAcc));

echo "\n" . ($bad ? "$bad fallo(s) de " . ($ok + $bad) : "Todo correcto: $ok comprobaciones") . "\n";
exit($bad ? 1 : 0);
