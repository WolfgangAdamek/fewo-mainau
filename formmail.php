<?php

date_default_timezone_set('Europe/Berlin');

header('Content-Type: text/plain; charset=UTF-8');
header('Cache-Control: no-store');

// Nur POST-Anfragen zulassen
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('error');
}

// Session konfigurieren
ini_set('session.use_strict_mode', '1');

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => true,
    'httponly' => true,
    'samesite' => 'Strict'
]);

session_start();

// Formularfeld sicher auslesen
function getField($key) {
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

// Abgewiesene Anfrage protokollieren
function rejectRequest($reason) {
    error_log('Formmail: Anfrage abgewiesen - ' . $reason);
    http_response_code(400);
    exit('error');
}

// ----------------------------------------
// 1. Sicherheits-Token pruefen
// ----------------------------------------

$token = getField('form_token');

if (
    $token === '' ||
    empty($_SESSION['form_token']) ||
    !hash_equals($_SESSION['form_token'], $token)
) {
    rejectRequest('Ungueltiger Token');
}

// ----------------------------------------
// 2. Zeitpruefung
// ----------------------------------------

$form_time = $_SESSION['form_time'] ?? 0;
$elapsed = time() - $form_time;

// Mindestens 2 Sekunden, maximal 24 Stunden
if ($elapsed < 2 || $elapsed > 86400) {
    rejectRequest('Ungueltige Formularzeit');
}

// Token nur einmal verwenden
unset($_SESSION['form_token']);
unset($_SESSION['form_time']);

session_write_close();

// ----------------------------------------
// 3. Honeypot
// ----------------------------------------

if (
    getField('Mobile:') !== '' ||
    getField('Fax:') !== ''
) {
    rejectRequest('Honeypot');
}

// ----------------------------------------
// 4. Formularfelder auslesen
// ----------------------------------------

$name = getField('Name:');
$email = getField('Email:');
$nachricht = getField('Nachricht:');
$datenschutz = getField('Zustimmung_Datenschutz:');

// Pflichtfelder
if ($name === '' || $email === '') {
    rejectRequest('Pflichtfelder fehlen');
}

// Email-Adresse validieren
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    rejectRequest('Ungueltige Email-Adresse');
}

// Datenschutz-Zustimmung
if ($datenschutz !== 'ja') {
    rejectRequest('Datenschutz fehlt');
}

// ----------------------------------------
// 5. Spamfilter
// ----------------------------------------

$spam_patterns = [
    'free ai api',
    'freeapikey',
    'free api key',
    'freeaiapi',
    'freeapikeygroq.com'
];

$spam_text = $name . ' ' . $email . ' ' . $nachricht;

foreach ($spam_patterns as $pattern) {
    if (stripos($spam_text, $pattern) !== false) {
        rejectRequest('Bekanntes Spam-Muster');
    }
}

// Absender mit api@ blockieren
if (preg_match('/^api@/i', $email)) {
    rejectRequest('Spam-Absender');
}

// ----------------------------------------
// 6. Erlaubte Felder und Eingabelaengen
// ----------------------------------------

$allowed_fields = [
    'Buchungszeitraum:'       => 200,
    'Email:'                  => 254,
    'Nachricht:'              => 10000,
    'Name:'                   => 200,
    'PLZ/Wohnort:'            => 200,
    'Personenzahl:'           => 50,
    'Strasse:'                => 200,
    'Telefon:'                => 100,
    'Wohnung:'                => 100,
    'Zustimmung_Datenschutz:' => 10
];

foreach ($allowed_fields as $feld => $max_length) {
    if (strlen(getField($feld)) > $max_length) {
        rejectRequest('Eingabe zu lang');
    }
}

// ----------------------------------------
// 7. Email vorbereiten
// ----------------------------------------

$email_from = 'kontakt@fewo-mainau.de';
$mailto = 'kontakt@fewo-mainau.de';
$subject = 'Anfrage Ferienwohnung Mainau';

$wochentage = [
    'Sonntag',
    'Montag',
    'Dienstag',
    'Mittwoch',
    'Donnerstag',
    'Freitag',
    'Samstag'
];

$tag = $wochentage[date('w')];
$datum = date('d.m.Y');
$uhrzeit = date('H:i');

$msg = ">> Gesendet am $tag, den $datum ";
$msg .= "um $uhrzeit Uhr von $name\n\n";

foreach ($allowed_fields as $feld => $max_length) {

    $wert = getField($feld);

    // Platzhalter nicht in die Mail uebernehmen
    if (
        $wert === 'Wohnungsauswahl' ||
        $wert === 'Personenzahl'
    ) {
        $wert = '';
    }

    $clean_value = preg_replace(
        "/\r\n|\r|\n/",
        PHP_EOL,
        $wert
    );

    $msg .= "$feld $clean_value\n";
}

// Mail-Header
$header = "From: $email_from\r\n";
$header .= "Reply-To: $email\r\n";
$header .= "MIME-Version: 1.0\r\n";
$header .= "Content-Type: text/plain; charset=UTF-8\r\n";
$header .= "Content-Transfer-Encoding: 8bit\r\n";

// ----------------------------------------
// 8. Email versenden
// ----------------------------------------

$mail_senden = mail(
    $mailto,
    $subject,
    $msg,
    $header
);

if ($mail_senden === true) {
    echo 'success';
} else {
    error_log('Formmail: Mailversand fehlgeschlagen');
    http_response_code(500);
    echo 'error';
}