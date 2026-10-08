<?php
/**
 * Verarbeitet das Eigentümer-Kontaktformular und sendet eine E-Mail.
 * Läuft auf jedem Standard-Webspace mit PHP und mail()-Funktion.
 */

// Empfänger und Absender der Formular-Mails. Der Absender muss eine Adresse
// der eigenen Domain sein (SPF/DKIM), sonst landen Mails oft im Spam.
const EMPFAENGER = 'info@schleiblick.de';
const ABSENDER   = 'noreply@schleiagentur.de';
const BETREFF    = 'Neue Eigentümer-Anfrage über schleiagentur.de';

/*
 * Spamschutz mCaptcha – Zugangsdaten stehen NICHT im Repository.
 * Der Administrator legt die Datei "anfrage-config.php" im Ordner "private" neben dem Web-Verzeichnis an
 * (Spezialverzeichnis des Webservers für sensible Daten, z. B. /private/anfrage-config.php):
 *
 *   <?php
 *   return [
 *       'mcaptcha_instanz' => 'https://captcha.2sm.de',
 *       'mcaptcha_sitekey' => 'SITEKEY-AUS-DEM-DASHBOARD',
 *       'mcaptcha_secret'  => 'ACCOUNT-SECRET-AUS-DEM-DASHBOARD',
 *
 *       // Optional, aber empfohlen: Versand per SMTP (sonst PHP mail())
 *       'smtp_host'     => 'mail.example.de',
 *       'smtp_port'     => 587,
 *       'smtp_secure'   => 'tls',
 *       'smtp_user'     => 'noreply@schleiagentur.de',
 *       'smtp_passwort' => 'PASSWORT',
 *   ];
 */
$konfig = [];
$konfigDatei = dirname(__DIR__) . '/private/anfrage-config.php';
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

/**
 * Versand per SMTP mit PHPMailer (empfohlen). Zugangsdaten aus anfrage-config.php:
 *   'smtp_host'     => 'mail.example.de',
 *   'smtp_port'     => 587,            // 587 = STARTTLS, 465 = SSL
 *   'smtp_secure'   => 'tls',          // 'tls' (STARTTLS) oder 'ssl'
 *   'smtp_user'     => 'noreply@schleiagentur.de',
 *   'smtp_passwort' => '…',
 */
function sendeSmtp(array $konfig, string $antwortAn, string $antwortName, string $text): bool
{
    require_once __DIR__ . '/lib/phpmailer/Exception.php';
    require_once __DIR__ . '/lib/phpmailer/PHPMailer.php';
    require_once __DIR__ . '/lib/phpmailer/SMTP.php';

    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = $konfig['smtp_host'];
        $mail->Port       = (int) ($konfig['smtp_port'] ?? 587);
        $mail->SMTPSecure = ($konfig['smtp_secure'] ?? 'tls') === 'ssl'
            ? PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
            : PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->SMTPAuth   = true;
        $mail->Username   = $konfig['smtp_user'] ?? ABSENDER;
        $mail->Password   = $konfig['smtp_passwort'] ?? '';
        $mail->Timeout    = 15;
        $mail->CharSet    = 'UTF-8';

        $mail->setFrom($konfig['smtp_absender'] ?? ABSENDER, 'SchleiAgentur Website');
        $mail->addAddress($konfig['empfaenger'] ?? EMPFAENGER);
        $mail->addReplyTo($antwortAn, $antwortName);
        $mail->Subject = BETREFF;
        $mail->Body    = $text;

        return $mail->send();
    } catch (Throwable $e) {
        error_log('anfrage.php SMTP-Fehler: ' . $mail->ErrorInfo);
        return false;
    }
}

/** Fallback: Versand über PHP mail(), falls kein SMTP konfiguriert ist. */
function sendeMail(string $antwortAn, string $text): bool
{
    $headers = [
        'From: SchleiAgentur Website <' . ABSENDER . '>',
        'Reply-To: ' . $antwortAn,
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
    ];
    $betreff = '=?UTF-8?B?' . base64_encode(BETREFF) . '?=';
    return mail(EMPFAENGER, $betreff, $text, implode("\r\n", $headers));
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

$ok = !empty($konfig['smtp_host'])
    ? sendeSmtp($konfig, $email, $name, $text)
    : sendeMail($email, $text);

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
