<?php

declare(strict_types=1);

require __DIR__ . '/src/auth.php';
require __DIR__ . '/src/mail-template.php';
require __DIR__ . '/src/stromer-template.php';

$currentUser = authRequireLogin();

function redirectWithMessage(string $status, string $message): never
{
    $mailType = (string) ($_POST['mail_type'] ?? 'bike');
    if ($mailType === 'stromer') {
        $_SESSION['stromer_flash'] = ['status' => $status, 'message' => $message];
        if (isset($GLOBALS['stromerActiveRequest'])) {
            $_SESSION['stromer_requests'][$GLOBALS['stromerActiveRequest']] = ['status' => $status, 'message' => $message];
        }
        if ($status === 'success') {
            unset($_SESSION['stromer_draft']);
        } else {
            $draft = [];
            foreach (['customer_name' => 100, 'customer_email' => 190, 'stromer_model' => 20, 'stromer_preference' => 20, 'frame_size' => 60, 'mail_subject' => 150, 'mail_body' => 4000] as $key => $limit) {
                if (isset($_POST[$key]) && is_string($_POST[$key])) $draft[$key] = mb_substr($_POST[$key], 0, $limit);
            }
            $_SESSION['stromer_draft'] = $draft;
        }
        header('Location: stromer-actie.php', true, 303);
        exit;
    }
    $target = $mailType === 'collect_go' ? 'collect-go.php' : 'index.php';
    header('Location: ' . $target . '?status=' . urlencode($status) . '&message=' . urlencode($message));
    exit;
}

function cleanHeaderValue(string $value): string
{
    return trim(str_replace(["\r", "\n"], '', $value));
}

function buildEml(string $name, string $email, string $subject, string $htmlBody, string $textBody): string
{
    $boundary = 'aab_' . bin2hex(random_bytes(16));
    $fromName = cleanHeaderValue(MAIL_FROM_NAME);
    $fromAddress = cleanHeaderValue(MAIL_FROM_ADDRESS);
    $toAddress = cleanHeaderValue($email);
    $encodedSubject = mb_encode_mimeheader($subject, 'UTF-8', 'B', "\r\n");
    $encodedFromName = mb_encode_mimeheader($fromName, 'UTF-8', 'B', "\r\n");

    $headers = [
        'X-Unsent: 1',
        'From: ' . $encodedFromName . ' <' . $fromAddress . '>',
        'To: ' . $toAddress,
        'Subject: ' . $encodedSubject,
        'Date: ' . date(DATE_RFC2822),
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
    ];

    $eml = implode("\r\n", $headers) . "\r\n\r\n";
    $eml .= '--' . $boundary . "\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n";
    $eml .= quoted_printable_encode($textBody) . "\r\n\r\n";
    $eml .= '--' . $boundary . "\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n";
    $eml .= quoted_printable_encode($htmlBody) . "\r\n\r\n--" . $boundary . "--\r\n";
    return $eml;
}

function downloadEml(string $name, string $email, string $subject, string $htmlBody, string $textBody, string $mailType = 'bike', bool $fallback = false): never
{
    $eml = buildEml($name, $email, $subject, $htmlBody, $textBody);
    $safeFilename = preg_replace('/[^a-zA-Z0-9_-]+/', '-', strtolower($name));
    $prefix = $mailType === 'collect_go' ? 'collect-go-klaar-' : 'nieuwe-fiets-klaar-';
    $filename = ($fallback ? 'fallback-' : '') . $prefix . trim((string) $safeFilename, '-') . '.eml';
    header('Content-Type: message/rfc822');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($eml));
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo $eml;
    exit;
}

function requestGraphToken(): array
{
    $tokenUrl = 'https://login.microsoftonline.com/' . rawurlencode(MS_TENANT_ID) . '/oauth2/v2.0/token';
    $curl = curl_init($tokenUrl);
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_POSTFIELDS => http_build_query([
            'client_id' => MS_CLIENT_ID,
            'client_secret' => MS_CLIENT_SECRET,
            'scope' => MS_GRAPH_SCOPE,
            'grant_type' => 'client_credentials',
        ]),
    ]);
    $response = curl_exec($curl);
    $curlError = curl_error($curl);
    $httpStatus = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);

    if ($response === false) return [false, 'Netwerkfout bij Microsoft-login: ' . $curlError];
    $data = json_decode((string) $response, true);
    if ($httpStatus < 200 || $httpStatus >= 300 || !is_array($data) || empty($data['access_token'])) {
        $detail = is_array($data) ? (string) ($data['error_description'] ?? $data['error'] ?? 'Onbekende authenticatiefout') : 'Ongeldig antwoord van Microsoft';
        return [false, 'Microsoft-authenticatie mislukt: ' . mb_substr($detail, 0, 300)];
    }
    return [true, (string) $data['access_token']];
}

function getInlineLogoAttachment(): ?array
{
    $logoPath = __DIR__ . '/assets/aab-logo-email.jpg';
    $contentType = 'image/jpeg';
    if (!is_file($logoPath) || !is_readable($logoPath)) {
        $logoPath = __DIR__ . '/assets/aab-logo-stromer.png';
        $contentType = 'image/png';
    }
    if (!is_file($logoPath) || !is_readable($logoPath)) return null;
    $logoBytes = file_get_contents($logoPath);
    if ($logoBytes === false || $logoBytes === '') return null;

    return [
        '@odata.type' => '#microsoft.graph.fileAttachment',
        'name' => basename($logoPath),
        'contentType' => $contentType,
        'contentId' => 'aab-logo',
        'isInline' => true,
        'contentBytes' => base64_encode($logoBytes),
    ];
}

function sendViaGraph(string $accessToken, string $email, string $subject, string $htmlBody): array
{
    $endpoint = rtrim(MS_GRAPH_BASE_URL, '/') . '/users/' . rawurlencode(MAIL_FROM_ADDRESS) . '/sendMail';
    $message = [
        'subject' => $subject,
        'body' => ['contentType' => 'HTML', 'content' => $htmlBody],
        'toRecipients' => [['emailAddress' => ['address' => $email]]],
        'replyTo' => [['emailAddress' => ['address' => MAIL_REPLY_TO]]],
    ];

    $logoAttachment = getInlineLogoAttachment();
    if ($logoAttachment !== null) $message['attachments'] = [$logoAttachment];

    $payload = ['message' => $message, 'saveToSentItems' => true];
    $curl = curl_init($endpoint);
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $accessToken, 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ]);
    $response = curl_exec($curl);
    $curlError = curl_error($curl);
    $httpStatus = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);

    if ($response === false) return [false, 'Netwerkfout bij Microsoft Graph: ' . $curlError];
    if ($httpStatus === 202) return [true, ''];
    $data = json_decode((string) $response, true);
    $detail = is_array($data) ? (string) ($data['error']['message'] ?? 'Onbekende Microsoft Graph-fout') : 'Ongeldig antwoord van Microsoft Graph';
    return [false, 'Microsoft Graph-fout (' . $httpStatus . '): ' . mb_substr($detail, 0, 300)];
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirectWithMessage('error', 'Ongeldige aanvraag.');
$isStromer = ($_POST['mail_type'] ?? '') === 'stromer';
$requestId = (string) ($_POST['request_id'] ?? '');
if ($isStromer) {
    if (!preg_match('/\A[a-f0-9]{32}\z/', $requestId)) redirectWithMessage('error', 'Ongeldige verzendaanvraag.');
    $previous = $_SESSION['stromer_requests'][$requestId] ?? null;
    if (is_array($previous)) redirectWithMessage($previous['status'], $previous['message']);
}
if (!authVerifyCsrf($_POST['csrf_token'] ?? null)) redirectWithMessage('error', 'De sessie is verlopen. Herlaad de pagina en probeer opnieuw.');

$name = trim((string) ($_POST['customer_name'] ?? ''));
$email = trim((string) ($_POST['customer_email'] ?? ''));
$item = trim((string) ($_POST['bike_type'] ?? ''));
$pickupNote = trim((string) ($_POST['pickup_note'] ?? ''));
$mailType = (string) ($_POST['mail_type'] ?? 'bike');
$mode = (string) ($_POST['mode'] ?? 'graph');

if (!in_array($mailType, ['bike', 'collect_go', 'stromer'], true)) redirectWithMessage('error', 'Ongeldig mailtype.');
if ($name === '' || mb_strlen($name) > 100) redirectWithMessage('error', 'Vul een geldige klantnaam in.');
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) redirectWithMessage('error', 'Vul een geldig e-mailadres in.');
if ($isStromer) {
    $model = (string) ($_POST['stromer_model'] ?? '');
    $preference = (string) ($_POST['stromer_preference'] ?? '');
    $size = trim((string) ($_POST['frame_size'] ?? ''));
    if ($mode !== 'graph' || !isset(stromerModels()[$model], stromerPreferences()[$preference]) || mb_strlen($size) > 60) {
        redirectWithMessage('error', 'Controleer de fietsinteresse, voorkeur en framemaat.');
    }
    $item = 'Stromer leadopvolging: ' . stromerModels()[$model];
    $pickupNote = stromerPreferences()[$preference] . ($size !== '' ? ' · Framemaat ' . $size : ' · Framemaat onbekend');
}
if ($item === '' || mb_strlen($item) > 150) redirectWithMessage('error', $mailType === 'collect_go' ? 'Vul een geldig product in.' : 'Vul een geldige fietsomschrijving in.');
if (mb_strlen($pickupNote) > 500) redirectWithMessage('error', 'De extra boodschap is te lang.');

if ($isStromer) {
    $subject = (string) ($_POST['mail_subject'] ?? '');
    $textBody = (string) ($_POST['mail_body'] ?? '');
    if (trim($subject) === '' || trim($textBody) === '' || mb_strlen($subject) > 150 || mb_strlen($textBody) > 4000 || preg_match('/[\r\n]/', $subject)) {
        redirectWithMessage('error', 'Vul een geldig onderwerp en mailtekst in.');
    }
    $logo = getInlineLogoAttachment() !== null ? 'cid:aab-logo' : (defined('MAIL_LOGO_URL') ? (string) MAIL_LOGO_URL : 'https://www.aertsactionbike.cc/mailing-system/assets/aab-logo.svg');
    $htmlBody = buildStromerHtml($subject, $textBody, $logo);
    // PHP houdt de sessielock vast tijdens deze aanvraag. Reserveer de aanvraag
    // voor Graph wordt aangeroepen en hergebruik het resultaat bij een dubbelklik.
    $GLOBALS['stromerActiveRequest'] = $requestId;
    $_SESSION['stromer_requests'][$requestId] = ['status' => 'error', 'message' => 'Deze verzendaanvraag is al gestart. Controleer Verzonden items voordat je opnieuw verstuurt.'];
    $_SESSION['stromer_requests'] = array_slice($_SESSION['stromer_requests'], -20, null, true);
} elseif ($mailType === 'collect_go') {
    $subject = 'Je bestelling staat klaar voor afhaling';
    $htmlBody = buildCollectGoHtml($name, $item, $pickupNote);
    $textBody = buildCollectGoText($name, $item, $pickupNote);
} else {
    $subject = 'Je nieuwe fiets staat klaar voor afhaling';
    $htmlBody = buildMailHtml($name, $item, $pickupNote);
    $textBody = buildMailText($name, $item, $pickupNote);
}

authRotateCsrf();

if ($mode === 'eml') {
    authAudit($mailType === 'collect_go' ? 'collect_go_eml_created' : 'mail_eml_created');
    authLogMail((int) $currentUser['id'], $name, $email, $item, $pickupNote, $subject, 'eml', 'eml_created');
    downloadEml($name, $email, $subject, $htmlBody, $textBody, $mailType);
}

if (!defined('INTERNAL_SEND_ENABLED') || INTERNAL_SEND_ENABLED !== true) {
    $error = 'Interne send mode is niet ingeschakeld.';
    authLogMail((int) $currentUser['id'], $name, $email, $item, $pickupNote, $subject, 'graph', 'failed', $error);
    if (!$isStromer && defined('EML_FALLBACK_ENABLED') && EML_FALLBACK_ENABLED === true) downloadEml($name, $email, $subject, $htmlBody, $textBody, $mailType, true);
    redirectWithMessage('error', $error);
}

foreach (['MS_TENANT_ID','MS_CLIENT_ID','MS_CLIENT_SECRET','MS_GRAPH_BASE_URL','MS_GRAPH_SCOPE','MAIL_FROM_ADDRESS','MAIL_REPLY_TO'] as $constant) {
    if (!defined($constant) || trim((string) constant($constant)) === '' || str_contains((string) constant($constant), 'VUL_HIER')) {
        $error = 'De Microsoft Graph-configuratie is nog niet volledig ingesteld in src/config.php.';
        authLogMail((int) $currentUser['id'], $name, $email, $item, $pickupNote, $subject, 'graph', 'failed', $error);
        redirectWithMessage('error', $error);
    }
}

[$tokenOk, $tokenResult] = requestGraphToken();
if (!$tokenOk) {
    error_log($tokenResult);
    authLogMail((int) $currentUser['id'], $name, $email, $item, $pickupNote, $subject, 'graph', 'failed', $tokenResult);
    if (!$isStromer && defined('EML_FALLBACK_ENABLED') && EML_FALLBACK_ENABLED === true) downloadEml($name, $email, $subject, $htmlBody, $textBody, $mailType, true);
    redirectWithMessage('error', $tokenResult);
}

[$sendOk, $sendError] = sendViaGraph($tokenResult, $email, $subject, $htmlBody);
if (!$sendOk) {
    error_log($sendError);
    authAudit($isStromer ? 'stromer_graph_failed' : ($mailType === 'collect_go' ? 'collect_go_graph_failed' : 'mail_graph_failed'));
    authLogMail((int) $currentUser['id'], $name, $email, $item, $pickupNote, $subject, 'graph', 'failed', $sendError);
    if (!$isStromer && defined('EML_FALLBACK_ENABLED') && EML_FALLBACK_ENABLED === true) downloadEml($name, $email, $subject, $htmlBody, $textBody, $mailType, true);
    redirectWithMessage('error', $isStromer ? 'Verzending niet bevestigd. Controleer Verzonden items in Outlook vóór je opnieuw probeert. ' . $sendError : $sendError);
}

authAudit($isStromer ? 'stromer_graph_sent' : ($mailType === 'collect_go' ? 'collect_go_graph_sent' : 'mail_graph_sent'));
authLogMail((int) $currentUser['id'], $name, $email, $item, $pickupNote, $subject, 'graph', 'sent');
if ($isStromer) redirectWithMessage('success', 'De Stromer-opvolgmail is door Microsoft 365 aanvaard voor verzending. Aflevering bij de klant is niet bevestigd.');
redirectWithMessage('success', ($mailType === 'collect_go' ? 'De Collect & Go-mail werd verstuurd naar ' : 'De mail werd rechtstreeks via Microsoft 365 verstuurd naar ') . $email . '.');
