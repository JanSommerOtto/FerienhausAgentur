<?php
/**
 * Verarbeitet das Eigentümer-Kontaktformular und sendet eine E-Mail.
 * Läuft auf jedem Standard-Webspace mit PHP und mail()-Funktion.
 */

// Empfänger und Absender der Formular-Mails. Der Absender muss eine Adresse
// der eigenen Domain sein (SPF/DKIM), sonst landen Mails oft im Spam.
const EMPFAENGER = 'info@schleiagentur.de';
const ABSENDER   = 'website@schleiagentur.de';
const BETREFF    = 'Neue Eigentümer-Anfrage über schleiagentur.de';

/*
 * Spamschutz mCaptcha – Zugangsdaten stehen NICHT im Repository.
 * Der Administrator legt eine Datei "anfrage-config.php" EINE EBENE ÜBER dem Web-Verzeichnis an:
 *
 *   <?php
 *   return [
 *       'mcaptcha_instanz' => 'https://captcha.2sm.de',
 *       'mcaptcha_sitekey' => 'SITEKEY-AUS-DEM-DASHBOARD',
 *       'mcaptcha_secret'  => 'ACCOUNT-SECRET-AUS-DEM-DASHBOARD',
 *   ];
 */
$konfig = [];
$konfigDatei = dirname(__DIR__) . '/anfrage-config.php';
if (is_file($konfigDatei)) {
    $konfig = (array) require $konfigDatei;
}

function fehlerseite(int $status, string $titel, string $text): void
{
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="de"><meta charset="utf-8"><title>' . htmlspecialchars($titel) . '</title>'
        . '<body style="font-family:sans-serif;max-width:40rem;margin:4rem auto;padding:0 1rem">'
        . '<h1>' . htmlspecialchars($titel) . '</h1><p>' . $text . '</p>'
        . '<p><a href="javascript:history.back()">Zurück zum Formular</a></p></body></html>';
    exit;
}

/** Prüft das mCaptcha-Token beim eigenen mCaptcha-Server. */
function captchaGueltig(array $konfig, string $token): bool
{
    if ($token === '' || empty($konfig['mcaptcha_secret']) || empty($konfig['mcaptcha_sitekey'])) {
        return false;
    }
    $url  = rtrim($konfig['mcaptcha_instanz'] ?? 'https://captcha.2sm.de', '/') . '/api/v1/pow/siteverify';
    $body = json_encode([
        'token'  => $token,
        'key'    => $konfig['mcaptcha_sitekey'],
        'secret' => $konfig['mcaptcha_secret'],
    ]);
    $kontext = stream_context_create(['http' => [
        'method'        => 'POST',
        'header'        => "Content-Type: application/json\r\n",
        'content'       => $body,
        'timeout'       => 8,
        'ignore_errors' => true,
    ]]);
    $antwort = @file_get_contents($url, false, $kontext);
    if ($antwort === false) {
        return false;
    }
    $daten = json_decode($antwort, true);
    return is_array($daten) && ($daten['valid'] ?? false) === true;
}

function feld(string $name, int $max = 200): string
{
    $wert = trim((string)($_POST[$name] ?? ''));
    $wert = str_replace(["\r", "\n"], ' ', $wert);
    return mb_substr($wert, 0, $max);
}

function zurueck(string $pfad): void
{
    header('Location: ' . $pfad, true, 303);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    zurueck('/#kontakt');
}

// Honeypot: Bots füllen das versteckte Feld aus – stillschweigend "erfolgreich" beenden.
if (!empty($_POST['website'])) {
    zurueck('/danke/');
}

// mCaptcha: ohne gültiges Token keine E-Mail
if (!captchaGueltig($konfig, trim((string)($_POST['mcaptcha__token'] ?? '')))) {
    fehlerseite(
        400,
        'Spamschutz nicht bestätigt',
        'Bitte bestätigen Sie im Formular kurz den Spamschutz („Ich bin kein Roboter“) und senden Sie die Anfrage erneut. '
        . 'Alternativ erreichen Sie uns telefonisch.'
    );
}

$name         = feld('name');
$email        = feld('email');
$telefon      = feld('telefon', 50);
$ort          = feld('ort');
$objektart    = feld('objektart', 50);
$schlafzimmer = feld('schlafzimmer', 20);
$vermietet    = feld('vermietet', 10);
$nachricht    = mb_substr(trim((string)($_POST['nachricht'] ?? '')), 0, 5000);
$datenschutz  = ($_POST['datenschutz'] ?? '') === 'ja';

if ($name === '' || $ort === '' || !$datenschutz || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="de"><meta charset="utf-8"><title>Angaben unvollständig</title>'
        . '<body style="font-family:sans-serif;max-width:40rem;margin:4rem auto;padding:0 1rem">'
        . '<h1>Angaben unvollständig</h1>'
        . '<p>Bitte füllen Sie Name, eine gültige E-Mail-Adresse und den Ort aus und stimmen Sie der Datenschutzerklärung zu.</p>'
        . '<p><a href="javascript:history.back()">Zurück zum Formular</a></p></body></html>';
    exit;
}

$text = "Neue Anfrage von der Eigentümer-Landingpage\n"
      . "===========================================\n\n"
      . "Name:          $name\n"
      . "E-Mail:        $email\n"
      . "Telefon:       " . ($telefon ?: '–') . "\n"
      . "Ort:           $ort\n"
      . "Objektart:     " . ($objektart ?: '–') . "\n"
      . "Schlafzimmer:  " . ($schlafzimmer ?: '–') . "\n"
      . "Vermietet:     " . ($vermietet ?: '–') . "\n\n"
      . "Nachricht:\n" . ($nachricht ?: '–') . "\n\n"
      . "Datenschutz-Einwilligung: ja\n"
      . "Gesendet am: " . date('d.m.Y H:i') . "\n";

$headers = [
    'From: SchleiAgentur Website <' . ABSENDER . '>',
    'Reply-To: ' . $email,
    'Content-Type: text/plain; charset=UTF-8',
    'Content-Transfer-Encoding: 8bit',
];

$betreff = '=?UTF-8?B?' . base64_encode(BETREFF) . '?=';
$ok = mail(EMPFAENGER, $betreff, $text, implode("\r\n", $headers));

if (!$ok) {
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="de"><meta charset="utf-8"><title>Fehler</title>'
        . '<body style="font-family:sans-serif;max-width:40rem;margin:4rem auto;padding:0 1rem">'
        . '<h1>Das hat leider nicht geklappt</h1>'
        . '<p>Ihre Anfrage konnte nicht gesendet werden. Bitte rufen Sie uns an oder schreiben Sie direkt an '
        . htmlspecialchars(EMPFAENGER) . '.</p>'
        . '<p><a href="/">Zur Startseite</a></p></body></html>';
    exit;
}

zurueck('/danke/');
