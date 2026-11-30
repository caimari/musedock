<?php
require __DIR__.'/bootstrap.php';
$r=new ReflectionMethod(Screenart\Musedock\Controllers\Frontend\HomeController::class,'isPublicationDue');$r->setAccessible(true);
$cases=[
 [null,true],['',true],
 [new DateTime('-1 day'),true],[new DateTime('+1 day'),false],
 [new DateTimeImmutable('-1 day'),true],[new DateTimeImmutable('+1 day'),false],
 [date('Y-m-d H:i:s',time()-3600),true],[date('Y-m-d H:i:s',time()+3600),false],
 ['not-a-date',false],[(object)['date'=>'2026-01-01'],false]
];
foreach($cases as [$date,$expected])if($r->invoke(null,$date)!==$expected)throw new RuntimeException('Publication date regression');
echo "PASS: ten publication-date checks; mutable/immutable objects, strings, empty, invalid and future dates.\n";
