<?php
require dirname(__DIR__).'/editorial/bootstrap.php';
use Screenart\Musedock\Services\LanguageUrl;
foreach(['/article?lang=en'=>'/article','/article?lang=es&utm_source=x'=>'/article?utm_source=x','/?lang=en&page=2'=>'/?page=2','/search?q=hello%20world&lang=es'=>'/search?q=hello%20world','/article?utm_source=x'=>null,'/article'=>null,'//evil.example/a?lang=en'=>null,'/article?lang%5B%5D=en'=>'/article'] as $input=>$want){if(LanguageUrl::withoutLanguageQuery($input)!==$want)throw new RuntimeException($input);}
echo "PASS: redundant language query removed, functional parameters retained, same-origin redirects only.\n";
