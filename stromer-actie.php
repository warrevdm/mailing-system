<?php
declare(strict_types=1);

require __DIR__ . '/src/auth.php';
require __DIR__ . '/src/stromer-template.php';
$currentUser = authRequireLogin();
header('Cache-Control: no-store, private');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        if (!authVerifyCsrf($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            throw new RuntimeException('Je sessie is verlopen. Herlaad de pagina.');
        }
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'import') {
            $file = $_FILES['leads'] ?? [];
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || ($file['size'] ?? 0) > 2000000 || !is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
                throw new RuntimeException('Kies een CSV-bestand van maximaal 2 MB.');
            }
            $data = ['leads' => stromerParseCsv($file['tmp_name'])];
        } elseif ($action === 'draft') {
            $name = trim((string) ($_POST['customer_name'] ?? ''));
            $model = (string) ($_POST['stromer_model'] ?? '');
            $preference = (string) ($_POST['stromer_preference'] ?? '');
            $size = trim((string) ($_POST['frame_size'] ?? ''));
            if ($name === '' || mb_strlen($name) > 100 || mb_strlen($size) > 60 || !isset(stromerModels()[$model], stromerPreferences()[$preference])) {
                throw new RuntimeException('Controleer de naam, interesse, voorkeur en framemaat.');
            }
            $data = stromerDraft($name, $model, $preference, $size, (string) $currentUser['name']);
        } elseif ($action === 'preview') {
            $subject = (string) ($_POST['mail_subject'] ?? '');
            $body = (string) ($_POST['mail_body'] ?? '');
            if (trim($subject) === '' || trim($body) === '' || mb_strlen($subject) > 150 || mb_strlen($body) > 4000 || preg_match('/[\r\n]/', $subject)) {
                throw new RuntimeException('Vul een geldig onderwerp en mailtekst in.');
            }
            $data = ['html' => buildStromerHtml($subject, $body, 'assets/aab-logo.svg')];
        } else {
            throw new RuntimeException('Ongeldige aanvraag.');
        }
        echo json_encode(['ok' => true] + $data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    } catch (RuntimeException $exception) {
        if (http_response_code() < 400) http_response_code(400);
        echo json_encode(['ok' => false, 'message' => $exception->getMessage()], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }
    exit;
}

$flash = $_SESSION['stromer_flash'] ?? [];
$draft = $_SESSION['stromer_draft'] ?? [];
unset($_SESSION['stromer_flash'], $_SESSION['stromer_draft']);
function fieldValue(string $key, string $default = ''): string
{
    global $draft;
    return stromerEscape((string) ($draft[$key] ?? $default));
}
?>
<!doctype html>
<html lang="nl-BE">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Stromer ST2 &amp; ST3 – leadopvolging | Aerts Action Bike</title>
<link rel="stylesheet" href="assets/style.css?v=20260825-comms1">
<link rel="stylesheet" href="assets/communication.css?v=20260825-1">
<style>
.stromer-page .app-shell{grid-template-columns:minmax(0,.68fr) minmax(0,1.32fr)}
.stromer-page select{width:100%;padding:12px;border:1px solid #d1d8d2;border-radius:8px;background:#fff;color:#172019;font:inherit}
.stromer-page .campaign-card{border-left:4px solid #60bb46;background:#f4f7f2;padding:16px;border-radius:8px;margin:18px 0}
.stromer-page .campaign-card strong{font-size:27px;color:#172019}
.stromer-page .form-panel{min-width:0}
.stromer-page .editor{min-height:320px;resize:vertical;line-height:1.55}
.stromer-page .form-grid{gap:12px 20px}
.stromer-page .actions{flex-wrap:wrap}
.stromer-page iframe{display:block;width:100%;height:min(68vh,750px);border:0;background:#fff}
.system-stromer.active{border-color:#60bb46;background:#eef8eb}
@media(max-width:850px){.stromer-page .app-shell{grid-template-columns:1fr}}
</style>
</head>
<body class="stromer-page">
<header class="topbar app-topbar" style="grid-template-columns:1fr auto;">
<div class="topbar-brand"><img src="assets/aab-logo.svg" alt="Aerts Action Bike"><div><strong>Interne mailingtool</strong><small><?= stromerEscape((string) $currentUser['name']) ?></small></div></div>
<nav class="topbar-actions"><a class="button button-secondary" href="communication-dashboard.php">Communicatie</a><?php if (($currentUser['role'] ?? '') === 'admin'): ?><a class="button button-secondary" href="admin.php">Gebruikersbeheer</a><?php endif; ?><a class="button button-secondary" href="logout.php">Uitloggen</a></nav>
</header>
<nav class="topbar-systems" aria-label="Kies mailsysteem" style="width:min(1120px,calc(100% - 32px));margin:12px auto 0;justify-content:center;flex-wrap:wrap;">
<a class="topbar-system system-bike" href="index.php"><span class="system-icon" aria-hidden="true">🚲</span><span class="system-copy"><strong>Nieuwe fiets</strong><small>Afhaling met afspraak</small></span></a>
<a class="topbar-system system-collect" href="collect-go.php"><span class="system-icon" aria-hidden="true">📦</span><span class="system-copy"><strong>Collect &amp; Go</strong><small>Product ophalen zonder afspraak</small></span></a>
<a class="topbar-system system-stromer active" href="stromer-actie.php" aria-current="page"><span class="system-icon" aria-hidden="true">⚡</span><span class="system-copy"><strong>Stromer ST2 &amp; ST3</strong><small>Leadopvolging</small></span></a>
</nav>
<main class="app-shell">
<section class="panel intro-panel">
<div class="brand-logo-wrap"><img src="assets/aab-logo.svg" alt="Aerts Action Bike" class="brand-logo"></div>
<p class="eyebrow">Campagne · Leadopvolging</p><h1>Stromer ST2 &amp; ST3</h1>
<p class="lead">Volg een aanvraag persoonlijk op met een mail op maat van de klant.</p>
<div class="campaign-card"><strong>€ 1.000 korting</strong><p>Per fiets bij aankoop én leasing. Uitsluitend op fysieke ST2- en ST3-winkelvoorraad in Kalmthout. Op = op.</p></div>
<div class="info-card"><strong>Voor je verstuurt</strong><p>Controleer de gegevens, bevestig geen maat of uitvoering zonder voorraadcheck en communiceer enkel het kortingsbedrag. Verstuur alleen naar klanten die een aanvraag deden.</p></div>
<div class="field" style="margin-top:22px"><label for="leadFile">Leads importeren (optioneel)</label><input id="leadFile" type="file" accept=".csv,text/csv"><small>CSV-export met naam, e-mail, model, aankoop/leasing en eventueel framemaat. Maximaal 2 MB / 1.000 geldige leads. Wordt niet permanent opgeslagen.</small><button type="button" class="button button-secondary" id="importButton">CSV inladen</button></div>
<div class="field"><label for="leadSelect">Selecteer een lead</label><select id="leadSelect" disabled><option value="">Geen leads ingeladen</option></select><small id="importStatus" role="status">Of vul de leadgegevens rechts manueel in.</small></div>
</section>
<section class="panel form-panel">
<?php if (!empty($flash['message'])): ?><div class="alert <?= ($flash['status'] ?? '') === 'success' ? 'success' : 'error' ?>" role="status"><?= stromerEscape((string) $flash['message']) ?></div><?php endif; ?>
<form id="stromerForm" method="post" action="send.php">
<input type="hidden" name="csrf_token" value="<?= stromerEscape(authCsrfToken()) ?>">
<input type="hidden" name="mail_type" value="stromer"><input type="hidden" name="mode" value="graph">
<input type="hidden" name="request_id" value="<?= bin2hex(random_bytes(16)) ?>">
<div class="form-grid">
<div class="field"><label for="customer_name">Naam klant</label><input id="customer_name" name="customer_name" required maxlength="100" autocomplete="name" value="<?= fieldValue('customer_name') ?>"></div>
<div class="field"><label for="customer_email">E-mailadres</label><input id="customer_email" name="customer_email" type="email" required maxlength="190" autocomplete="email" value="<?= fieldValue('customer_email') ?>"></div>
<div class="field"><label for="stromer_model">Fietsinteresse</label><select id="stromer_model" name="stromer_model"><?php foreach (stromerModels() as $key => $label): ?><option value="<?= stromerEscape($key) ?>" <?= ($draft['stromer_model'] ?? 'undecided') === $key ? 'selected' : '' ?>><?= stromerEscape($label) ?></option><?php endforeach; ?></select></div>
<div class="field"><label for="stromer_preference">Voorkeur</label><select id="stromer_preference" name="stromer_preference"><?php foreach (stromerPreferences() as $key => $label): ?><option value="<?= stromerEscape($key) ?>" <?= ($draft['stromer_preference'] ?? 'undecided') === $key ? 'selected' : '' ?>><?= stromerEscape($label) ?></option><?php endforeach; ?></select></div>
<div class="field field-full"><label for="frame_size">Framemaat <span>(optioneel)</span></label><input id="frame_size" name="frame_size" maxlength="60" placeholder="Bijvoorbeeld M of L" value="<?= fieldValue('frame_size') ?>"></div>
</div>
<button type="button" class="button button-secondary" id="generateButton">Voorsteltekst genereren</button>
<p id="editorStatus" role="status" style="font-size:14px;margin:12px 0;">Het voorstel wordt gepersonaliseerd op basis van de ingevulde gegevens. Je kan onderwerp en tekst vrij aanpassen.</p>
<div class="field"><label for="mail_subject">Onderwerp</label><input id="mail_subject" name="mail_subject" required maxlength="150" value="<?= fieldValue('mail_subject') ?>"></div>
<div class="field"><label for="mail_body">Mailtekst</label><textarea class="editor" id="mail_body" name="mail_body" required maxlength="4000" rows="13"><?= fieldValue('mail_body') ?></textarea><small>De groene actieblok, contactknop, actielink en vaste bedrijfsfooter worden automatisch toegevoegd.</small></div>
<div class="actions"><button type="button" class="button button-secondary" id="previewButton">Voorbeeld bekijken</button><button type="submit" class="button button-primary" id="sendButton">Verstuur opvolgmail</button></div>
</form>
</section>
</main>
<dialog id="previewDialog"><div class="dialog-header"><div><p class="eyebrow">Voorbeeld opvolgmail</p><h2 id="previewSubject"></h2><small id="previewRecipient"></small></div><button class="icon-button" id="closePreview" type="button" aria-label="Sluiten">×</button></div><iframe title="Voorbeeld van de Stromer-mail" id="previewFrame" sandbox=""></iframe></dialog>
<script>
(() => {
    const form = document.getElementById('stromerForm');
    const el = id => document.getElementById(id);
    const status = el('editorStatus'), subject = el('mail_subject'), body = el('mail_body');
    const send = el('sendButton'), generate = el('generateButton'), select = el('leadSelect');
    const fields = ['customer_name','customer_email','stromer_model','stromer_preference','frame_size'];
    let leads = [], dirty = !!(subject.value || body.value), revision = 0, pending = false, sending = false, previousLead = '';
    function syncButtons() { send.disabled = pending || sending; generate.disabled = pending || sending; }
    async function request(action, data = new FormData(form)) {
        data.set('action', action);
        data.set('csrf_token', form.elements.csrf_token.value);
        const response = await fetch('stromer-actie.php', {method:'POST', body:data, credentials:'same-origin', cache:'no-store'});
        const result = await response.json();
        if (!response.ok || !result.ok) throw new Error(result.message || 'Aanvraag mislukt.');
        return result;
    }
    async function draft(force = false) {
        if (sending || !el('customer_name').value.trim()) return;
        if (dirty && !force) { status.textContent = 'Gegevens gewijzigd. Controleer de tekst of genereer een nieuw voorstel.'; return; }
        const ticket = ++revision;
        pending = true; syncButtons(); status.textContent = 'Voorstel opmaken…';
        try {
            const result = await request('draft');
            if (ticket !== revision) return;
            subject.value = result.subject; body.value = result.body; dirty = false;
            status.textContent = 'Voorstel klaar. Pas de tekst aan zoals je wilt en bekijk het voorbeeld.';
        } catch (error) { if (ticket === revision) status.textContent = error.message; }
        finally { if (ticket === revision) { pending = false; syncButtons(); } }
    }
    generate.addEventListener('click', () => {
        if (dirty && !confirm('Je aangepaste onderwerp en mailtekst vervangen door een nieuw voorstel?')) return;
        draft(true);
    });
    fields.filter(id => id !== 'customer_email').forEach(id => el(id).addEventListener('change', () => draft()));
    [subject,body].forEach(input => input.addEventListener('input', () => { dirty = true; revision++; pending = false; syncButtons(); }));
    el('importButton').addEventListener('click', async () => {
        const file = el('leadFile').files[0];
        if (!file) { el('importStatus').textContent = 'Kies eerst een CSV-bestand.'; return; }
        const button = el('importButton'); button.disabled = true;
        try {
            const data = new FormData(); data.set('leads',file);
            const result = await request('import',data); leads = result.leads;
            select.replaceChildren(new Option('Kies een lead',''));
            leads.forEach((lead,i) => select.add(new Option((lead.name || 'Naam onbekend') + ' — ' + lead.email,String(i))));
            select.disabled = !leads.length; previousLead = '';
            el('importStatus').textContent = leads.length + ' geldige leads ingeladen. Selecteer een lead om de gegevens over te nemen.';
        } catch(error) { el('importStatus').textContent = error.message; }
        finally { button.disabled = false; }
    });
    select.addEventListener('change', () => {
        if (select.value === '') { previousLead = ''; return; }
        if ((subject.value || body.value) && !confirm('De huidige gegevens en tekst vervangen door deze lead?')) { select.value = previousLead; return; }
        const lead = leads[Number(select.value)];
        if (!lead) return;
        previousLead = select.value;
        el('customer_name').value = lead.name; el('customer_email').value = lead.email;
        el('stromer_model').value = lead.model; el('stromer_preference').value = lead.preference; el('frame_size').value = lead.size;
        subject.value = ''; body.value = ''; dirty = false; revision++; pending = false; syncButtons();
        if (lead.name) draft(true); else status.textContent = 'Vul de ontbrekende naam in om de voorsteltekst te maken.';
    });
    el('previewButton').addEventListener('click', async () => {
        if (pending || sending || !form.reportValidity()) return;
        try {
            const data = new FormData(form);
            const result = await request('preview',data);
            el('previewSubject').textContent = data.get('mail_subject');
            el('previewRecipient').textContent = 'Naar: ' + data.get('customer_email');
            el('previewFrame').srcdoc = result.html; el('previewDialog').showModal();
        } catch(error) { status.textContent = error.message; }
    });
    el('closePreview').addEventListener('click', () => el('previewDialog').close());
    form.addEventListener('submit', event => {
        if (sending || pending) { event.preventDefault(); return; }
        if (!confirm('Verstuur deze versie naar ' + el('customer_email').value + '?')) { event.preventDefault(); return; }
        sending = true; syncButtons(); send.textContent = 'Opvolgmail wordt verstuurd…';
    });
    window.addEventListener('pageshow', event => { if (event.persisted) location.reload(); });
})();
</script>
</body></html>
