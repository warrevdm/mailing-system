<?php

declare(strict_types=1);

function stromerModels(): array
{
    return ['st2' => 'Stromer ST2', 'st3' => 'Stromer ST3', 'both' => 'Stromer ST2 en ST3', 'undecided' => 'Stromer ST2 / ST3 (nog niet gekozen)'];
}

function stromerPreferences(): array
{
    return ['buy' => 'Particulier kopen', 'lease' => 'Leasing', 'undecided' => 'Nog niet beslist'];
}

function stromerDraft(string $name, string $model, string $preference, string $size, string $employee): array
{
    $first = preg_split('/\s+/u', trim($name))[0] ?: trim($name);
    $interest = match ($model) {
        'st2' => 'de Stromer ST2',
        'st3' => 'de Stromer ST3',
        'both' => 'de Stromer ST2 én ST3',
        default => 'onze Stromer-actie',
    };
    $subject = match ($preference) {
        'lease' => 'Je leasingaanvraag voor ' . $interest,
        'buy' => 'Je aanvraag voor ' . $interest,
        default => 'Even terugkomen op je interesse in ' . $interest,
    };
    $intro = "Dag {$first},\n\nBedankt voor je aanvraag en je interesse in {$interest}.";
    $intro .= match ($preference) {
        'lease' => ' Je gaf aan dat je de fiets graag wilt leasen. Ook bij leasing krijg je dezelfde € 1.000 korting per fiets.',
        'buy' => ' Je gaf aan dat je de fiets particulier wilt aankopen. Je krijgt € 1.000 korting per fiets, ook bij leasing.',
        default => ' Of je nu particulier koopt of leaset: je krijgt € 1.000 korting per fiets.',
    };
    $intro .= ' De actie geldt op alle Stromer ST2- en ST3-fietsen die fysiek op voorraad staan in onze winkel in Kalmthout. Op = op.';
    $next = trim($size) === ''
        ? 'Welke framemaat zoek je? Dan kijk ik graag voor je na wat we nog in onze winkelvoorraad hebben.'
        : 'Je gaf framemaat ' . trim($size) . ' door. Ik kijk graag voor je na wat we nog in die maat in onze winkelvoorraad hebben.';
    if ($model === 'both' || $model === 'undecided') {
        $next .= ' Ik help je ook graag kiezen tussen de ST2 en ST3.';
    }
    if ($preference === 'lease') {
        $next .= ' Ik help je graag verder met een persoonlijk leasevoorstel.';
    } elseif ($preference === 'undecided') {
        $next .= ' Ik licht ook graag de mogelijkheden voor aankoop en leasing toe.';
    }
    $signature = trim($employee) ?: 'Team Aerts Action Bike';
    return ['subject' => $subject, 'body' => $intro . "\n\n" . $next . "\n\nSportieve groeten,\n" . $signature . "\nAerts Action Bike"];
}

function stromerEscape(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function buildStromerHtml(string $subject, string $body, string $logo = 'cid:aab-logo'): string
{
    $title = stromerEscape($subject);
    $logo = stromerEscape($logo);
    $message = nl2br(stromerEscape($body), false);
    return <<<HTML
<!doctype html>
<html lang="nl-BE"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{$title}</title></head>
<body style="margin:0;padding:0;background:#ffffff;color:#172019;font-family:Arial,Helvetica,sans-serif;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background:#ffffff;"><tr><td align="center" style="padding:16px 12px;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:620px;background:#ffffff;">
<tr><td align="center" style="padding:16px 20px 24px;border-bottom:3px solid #60bb46;"><img src="{$logo}" width="240" alt="Aerts Action Bike" style="display:block;width:240px;max-width:100%;height:auto;border:0;"></td></tr>
<tr><td style="padding:26px 20px 20px;font-size:16px;line-height:1.65;color:#263229;overflow-wrap:anywhere;">{$message}</td></tr>
<tr><td style="padding:0 20px 20px;"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background:#f4f7f2;border-left:4px solid #60bb46;"><tr><td style="padding:16px 18px;font-size:14px;line-height:1.5;color:#263229;"><strong style="font-size:24px;color:#172019;">€ 1.000 korting</strong><br>Op onze winkelvoorraad · Op = op</td></tr></table></td></tr>
<tr><td align="center" style="padding:0 20px 22px;"><table role="presentation" cellspacing="0" cellpadding="0" border="0"><tr><td bgcolor="#60bb46" style="border-radius:8px;"><a href="https://www.aertsactionbike.be/nl/customer/contact?id=2" style="display:inline-block;padding:15px 20px;color:#102012;font-size:16px;font-weight:bold;text-decoration:none;">Contacteer ons verkoopteam</a></td></tr></table></td></tr>
<tr><td style="padding:0 20px 24px;font-size:14px;line-height:1.5;"><a href="https://www.aertsactionbike.be/nl/content/stromerpromo" style="color:#286720;text-decoration:underline;">Bekijk de volledige Stromer-actie</a></td></tr>
<tr><td style="padding:18px 20px;background:#eef1ed;color:#5b665e;font-size:13px;line-height:1.6;">Aerts Action Bike<br>Kapellensteenweg 394, 2920 Kalmthout<br>+32 (0)3 666 97 01 · www.aertsactionbike.be</td></tr>
</table></td></tr></table></body></html>
HTML;
}

function stromerParseCsv(string $path): array
{
    $file = fopen($path, 'rb');
    if (!$file) throw new RuntimeException('CSV kon niet worden geopend.');
    try {
        $first = fgets($file);
        if ($first === false) return [];
        rewind($file);
        $delimiter = ',';
        $max = 0;
        foreach ([',', ';', "\t"] as $candidate) {
            $count = count(str_getcsv($first, $candidate, '"', ''));
            if ($count > $max) { $delimiter = $candidate; $max = $count; }
        }
        $header = fgetcsv($file, 0, $delimiter, '"', '');
        if (!$header) return [];
        $keys = array_map(static fn($v) => trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower((string) $v)) ?? ''), $header);
        $find = static function (array $aliases) use ($keys): ?int {
            foreach ($aliases as $alias) { $i = array_search($alias, $keys, true); if ($i !== false) return $i; }
            return null;
        };
        $name = $find(['full name', 'naam', 'naam klant', 'volledige naam', 'customer name', 'name']);
        $email = $find(['email', 'e mail', 'email address', 'e mailadres', 'e mail adres', 'customer email']);
        $model = $find(['welk model interesseert je', 'welk model', 'fietsinteresse', 'model', 'bike type', 'interest']);
        $pref = $find(['denk je aan kopen of leasen', 'kopen of leasen', 'voorkeur', 'preference', 'purchase preference']);
        $size = $find(['framemaat', 'frame size', 'maat', 'frame maat', 'welke framemaat zoek je', 'welke framemaat']);
        if ($email === null) throw new RuntimeException('Geen e-mailkolom gevonden. Gebruik bijvoorbeeld Email of E-mailadres.');
        $rows = [];
        while (count($rows) < 1000 && ($row = fgetcsv($file, 0, $delimiter, '"', '')) !== false) {
            $get = static fn(?int $i): string => $i === null ? '' : trim((string) ($row[$i] ?? ''));
            $address = $get($email);
            if (!filter_var($address, FILTER_VALIDATE_EMAIL)) continue;
            $m = strtolower($get($model)); $p = strtolower($get($pref));
            $has2 = str_contains($m, 'st2'); $has3 = str_contains($m, 'st3');
            $modelValue = ($has2 && $has3) || str_contains($m, 'beide') ? 'both' : ($has2 ? 'st2' : ($has3 ? 'st3' : 'undecided'));
            $prefValue = str_contains($p, 'niet') || str_contains($p, 'twijfel') || str_contains($p, 'beide') || (str_contains($p, 'koop') && str_contains($p, 'leas')) || (str_contains($p, 'kopen') && str_contains($p, 'leas')) ? 'undecided' : (str_contains($p, 'leas') ? 'lease' : (str_contains($p, 'koop') || str_contains($p, 'kopen') || str_contains($p, 'particulier') ? 'buy' : 'undecided'));
            $rows[] = ['name' => $get($name), 'email' => $address, 'model' => $modelValue, 'preference' => $prefValue, 'size' => $get($size)];
        }
        return $rows;
    } finally { fclose($file); }
}
