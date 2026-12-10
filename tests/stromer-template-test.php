<?php
require __DIR__.'/../src/stromer-template.php';
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
foreach ([['Jan Peeters','st2','buy','L','particulier','framemaat L'],['Noor Test','st3','lease','','leasevoorstel','Welke framemaat zoek je?'],['Sam Test','both','undecided','','ST2 én ST3','Welke framemaat zoek je?']] as [$n,$m,$p,$s,$a,$b]) {
$d=stromerDraft($n,$m,$p,$s,'Testmedewerker');
check(str_contains($d['body'],$a)&&str_contains($d['body'],$b),'personalisation');
check(substr_count($d['body'],'?')===($s===''?1:0),'size question');
check(str_contains($d['body'],'€ 1.000 korting')&&str_contains($d['body'],'Op = op')&&str_contains($d['body'],'Testmedewerker'),'campaign and signature');
$edited=$d['body']."\nEigen tekst <script>"; $html=buildStromerHtml('Eigen onderwerp',$edited);
check(str_contains($html,'Eigen onderwerp')&&str_contains($html,'Eigen tekst &lt;script&gt;')&&!str_contains($html,'<script>'),'exact edited text escaped');
check(str_contains($html,'cid:aab-logo')&&substr_count($html,'Contacteer ons verkoopteam')===1&&str_contains($html,'/nl/content/stromerpromo'),'layout links');
echo "$m / $p OK\n";
}
$f=tempnam(sys_get_temp_dir(),'csv');file_put_contents($f,"\xEF\xBB\xBFFull name;Email;Welk model interesseert je?;Denk je aan kopen of leasen?;Framemaat\nJan;jan@example.test;ST2;Kopen;L\nNoor;noor@example.test;ST3;Leasing;\nSam;sam@example.test;Beide;Nog niet beslist;\n");$rows=stromerParseCsv($f);unlink($f);check(count($rows)===3&&$rows[0]['preference']==='buy'&&$rows[1]['preference']==='lease'&&$rows[2]['model']==='both'&&$rows[0]['name']==='Jan','CSV');echo "CSV OK\n";
