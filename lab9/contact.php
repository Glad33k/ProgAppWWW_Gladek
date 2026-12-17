<?php

use PHPMailer\PHPMailer\PHPMailer;

function zapiszLogKontaktu(Throwable $e): void
{
    $katalogLogow = __DIR__ . '/logs';
    if (!is_dir($katalogLogow)) {
        mkdir($katalogLogow, 0750, true);
    }
    $wpis = '[' . date('Y-m-d H:i:s') . '] [KONTAKT] ' . get_class($e) . ': ' . $e->getMessage() . PHP_EOL;
    error_log($wpis, 3, $katalogLogow . '/app.log');
}

function wyslijMailSmtp(
    array $konfiguracjaMail,
    string $odbiorca,
    string $temat,
    string $tresc,
    ?string $replyTo = null
): void {
    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = (string)$konfiguracjaMail['smtp_host'];
    $mail->Port = (int)$konfiguracjaMail['smtp_port'];
    $mail->SMTPAuth = false;
    $mail->SMTPAutoTLS = false;
    $mail->CharSet = 'UTF-8';
    $mail->isHTML(false);

    $mail->setFrom(
        (string)$konfiguracjaMail['from_address'],
        (string)$konfiguracjaMail['from_name']
    );
    $mail->addAddress($odbiorca);

    if ($replyTo !== null && $replyTo !== '') {
        $mail->addReplyTo($replyTo);
    }

    $mail->Subject = $temat;
    $mail->Body = $tresc;
    $mail->send();
}

function sprawdzCsrfKontakt(): bool
{
    $token = $_POST['csrf_token'] ?? null;
    $sesja = $_SESSION['csrf_kontakt'] ?? null;
    return is_string($token) && is_string($sesja) && $sesja !== '' && hash_equals($sesja, $token);
}

function PokazKontakt(array $stan = []): void
{
    $csrf = htmlspecialchars((string)($_SESSION['csrf_kontakt'] ?? ''), ENT_QUOTES, 'UTF-8');
    $komunikatBledu = (string)($stan['blad'] ?? '');
    $czySukces = (bool)($stan['sukces'] ?? false);
    $wartosci = $stan['wartosci'] ?? [];

    $email = htmlspecialchars((string)($wartosci['email'] ?? ''), ENT_QUOTES, 'UTF-8');
    $temat = htmlspecialchars((string)($wartosci['temat'] ?? ''), ENT_QUOTES, 'UTF-8');
    $tresc = htmlspecialchars((string)($wartosci['tresc'] ?? ''), ENT_QUOTES, 'UTF-8');
    ?>
    <section>
        <h2>Formularz kontaktowy</h2>

        <?php if ($czySukces): ?>
            <p role="status"><strong>Wiadomość została wysłana. Dziękujemy za kontakt.</strong></p>
        <?php endif; ?>

        <?php if ($komunikatBledu !== ''): ?>
            <p role="alert"><strong><?php echo htmlspecialchars($komunikatBledu, ENT_QUOTES, 'UTF-8'); ?></strong></p>
        <?php endif; ?>

        <form class="formularz-cms" method="post" action="index.php?idp=kontakt">
            <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">

            <label for="kontakt-email">Twój adres e-mail:</label>
            <input type="email" id="kontakt-email" name="email" value="<?php echo $email; ?>" required>

            <label for="kontakt-temat">Temat (3–120 znaków):</label>
            <input type="text" id="kontakt-temat" name="temat" value="<?php echo $temat; ?>" minlength="3" maxlength="120" required>

            <label for="kontakt-tresc">Treść wiadomości (10–2000 znaków):</label>
            <textarea id="kontakt-tresc" name="tresc" minlength="10" maxlength="2000" required><?php echo $tresc; ?></textarea>

            <div>
                <button type="submit">Wyślij wiadomość</button>
            </div>
        </form>
    </section>
    <?php
}

/**
 * Sprawdza typy, format i długość pól formularza kontaktowego bez wysyłki poczty i bez zmiany kodu HTTP.
 *
 * @param mixed $rawEmail Surowa wartość pola email z żądania POST.
 * @param mixed $rawTemat Surowa wartość pola temat z żądania POST.
 * @param mixed $rawTresc Surowa wartość pola tresc z żądania POST.
 * @return array Tablica z kluczami: ok (bool), blad (string) oraz wartosci (array: email, temat, tresc).
 */
function walidujDaneKontaktu($rawEmail, $rawTemat, $rawTresc): array
{
    $wartosci = [
        'email' => is_string($rawEmail) ? $rawEmail : '',
        'temat' => is_string($rawTemat) ? $rawTemat : '',
        'tresc' => is_string($rawTresc) ? $rawTresc : '',
    ];

    if (!is_string($rawEmail) || !is_string($rawTemat) || !is_string($rawTresc)) {
        return [
            'ok' => false,
            'blad' => 'Nieprawidłowy format danych formularza.',
            'wartosci' => $wartosci,
        ];
    }

    $email = trim($rawEmail);
    $temat = trim($rawTemat);
    $tresc = trim($rawTresc);

    $wartosci = [
        'email' => $email,
        'temat' => $temat,
        'tresc' => $tresc,
    ];

    if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        return [
            'ok' => false,
            'blad' => 'Podaj poprawny adres e-mail.',
            'wartosci' => $wartosci,
        ];
    }

    $dlugoscTematu = mb_strlen($temat, 'UTF-8');
    if ($dlugoscTematu < 3 || $dlugoscTematu > 120) {
        return [
            'ok' => false,
            'blad' => 'Temat musi mieć od 3 do 120 znaków.',
            'wartosci' => $wartosci,
        ];
    }

    $dlugoscTresci = mb_strlen($tresc, 'UTF-8');
    if ($dlugoscTresci < 10 || $dlugoscTresci > 2000) {
        return [
            'ok' => false,
            'blad' => 'Treść wiadomości musi mieć od 10 do 2000 znaków.',
            'wartosci' => $wartosci,
        ];
    }

    return [
        'ok' => true,
        'blad' => '',
        'wartosci' => $wartosci,
    ];
}

/**
 * Obsługuje wysyłkę formularza kontaktowego: sprawdza token CSRF, limit czasu oraz wynik walidacji danych, po czym wysyła wiadomość przez SMTP.
 *
 * Skutek uboczny: ustawia kod HTTP (403/429/400/503), przy błędzie SMTP zapisuje wpis do logs/app.log,
 * a przy sukcesie zapisuje czas wysyłki w sesji, wysyła wiadomość e-mail i przekierowuje kodem 303 (kończąc skrypt).
 *
 * @param array $konfiguracjaMail Konfiguracja SMTP oraz adresy nadawcy i odbiorcy z cfg_mail.php.
 * @return array Tablica stanu formularza (sukces, blad, wartosci) zwracana w przypadku błędu.
 */
function WyslijMailKontakt(array $konfiguracjaMail): array
{
    $rawEmail = $_POST['email'] ?? null;
    $rawTemat = $_POST['temat'] ?? null;
    $rawTresc = $_POST['tresc'] ?? null;

    $wartosciFormularza = [
        'email' => is_string($rawEmail) ? $rawEmail : '',
        'temat' => is_string($rawTemat) ? $rawTemat : '',
        'tresc' => is_string($rawTresc) ? $rawTresc : '',
    ];

    if (!sprawdzCsrfKontakt()) {
        http_response_code(403);
        return [
            'sukces' => false,
            'blad' => 'Nieprawidłowy lub brakujący token CSRF.',
            'wartosci' => $wartosciFormularza,
        ];
    }

    $ostatniaProba = $_SESSION['ostatnia_proba_kontakt'] ?? null;
    if (is_int($ostatniaProba) && (time() - $ostatniaProba) < 30) {
        http_response_code(429);
        return [
            'sukces' => false,
            'blad' => 'Zbyt wiele prób wysyłki. Odczekaj 30 sekund przed wysłaniem kolejnej wiadomości.',
            'wartosci' => $wartosciFormularza,
        ];
    }

    $walidacja = walidujDaneKontaktu($rawEmail, $rawTemat, $rawTresc);
    if (!$walidacja['ok']) {
        http_response_code(400);
        return [
            'sukces' => false,
            'blad' => $walidacja['blad'],
            'wartosci' => $walidacja['wartosci'],
        ];
    }

    $wartosciFormularza = $walidacja['wartosci'];
    $email = $wartosciFormularza['email'];
    $temat = $wartosciFormularza['temat'];
    $tresc = $wartosciFormularza['tresc'];

    $trescWiadomosci = "Adres nadawcy (Reply-To): {$email}\n"
        . "Temat klienta: {$temat}\n\n"
        . "Treść wiadomości:\n{$tresc}";

    try {
        wyslijMailSmtp(
            $konfiguracjaMail,
            (string)$konfiguracjaMail['contact_to'],
            'Nowa wiadomość z formularza kontaktowego',
            $trescWiadomosci,
            $email
        );
        $_SESSION['ostatnia_proba_kontakt'] = time();
        header('Location: index.php?idp=kontakt&wyslano=1', true, 303);
        exit;
    } catch (Throwable $e) {
        zapiszLogKontaktu($e);
        http_response_code(503);
        return [
            'sukces' => false,
            'blad' => 'Usługa pocztowa jest chwilowo niedostępna. Spróbuj ponownie później.',
            'wartosci' => $wartosciFormularza,
        ];
    }
}

function zapiszLogResetu(Throwable $e): void
{
    $katalogLogow = __DIR__ . '/logs';
    if (!is_dir($katalogLogow)) {
        mkdir($katalogLogow, 0750, true);
    }
    $wpis = '[' . date('Y-m-d H:i:s') . '] [RESET] ' . get_class($e) . ': ' . $e->getMessage() . PHP_EOL;
    error_log($wpis, 3, $katalogLogow . '/app.log');
}

function PrzypomnijHaslo(PDO $pdoAuth, array $konfiguracjaMail): array
{
    $rawEmail = $_POST['email'] ?? null;
    $wartosciFormularza = [
        'email' => is_string($rawEmail) ? $rawEmail : '',
    ];

    $tokenPost = $_POST['csrf_token'] ?? null;
    $tokenSesja = $_SESSION['csrf_reset'] ?? null;
    if (!is_string($tokenPost) || !is_string($tokenSesja) || $tokenSesja === '' || !hash_equals($tokenSesja, $tokenPost)) {
        http_response_code(403);
        return [
            'blad' => 'Nieprawidłowy lub brakujący token CSRF.',
            'wartosci' => $wartosciFormularza,
        ];
    }

    $ostatniaProba = $_SESSION['ostatnia_proba_reset'] ?? null;
    if (is_int($ostatniaProba) && (time() - $ostatniaProba) < 30) {
        http_response_code(429);
        return [
            'blad' => 'Zbyt wiele prób. Odczekaj 30 sekund przed kolejną próbą.',
            'wartosci' => $wartosciFormularza,
        ];
    }

    if (!is_string($rawEmail)) {
        http_response_code(400);
        return [
            'blad' => 'Nieprawidłowy format adresu e-mail.',
            'wartosci' => $wartosciFormularza,
        ];
    }

    $email = trim($rawEmail);
    $wartosciFormularza['email'] = $email;

    if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        http_response_code(400);
        return [
            'blad' => 'Podaj poprawny adres e-mail.',
            'wartosci' => $wartosciFormularza,
        ];
    }

    $_SESSION['ostatnia_proba_reset'] = time();

    try {
        $stmt = $pdoAuth->prepare('SELECT id, email FROM admin_accounts WHERE email = :email LIMIT 1');
        $stmt->execute([':email' => $email]);
        $konto = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($konto !== false) {
            $token = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $token);

            $stmtUpdate = $pdoAuth->prepare(
                'UPDATE admin_accounts
                 SET reset_token_hash = :token_hash,
                     reset_expires_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE)
                 WHERE id = :id'
            );
            $stmtUpdate->execute([
                ':token_hash' => $tokenHash,
                ':id' => (int)$konto['id'],
            ]);

            $adresBazowy = rtrim((string)$konfiguracjaMail['base_url'], '/');
            $linkResetu = $adresBazowy . '/reset_hasla.php?token=' . $token;

            $trescWiadomosci = "Otrzymaliśmy prośbę o ustawienie nowego hasła do panelu CMS.\n\n"
                . "Aby ustawić nowe hasło, otwórz poniższy link (ważny przez 15 minut):\n"
                . "{$linkResetu}\n\n"
                . "Jeśli to nie Ty wysłałeś prośbę, zignoruj tę wiadomość.";

            wyslijMailSmtp(
                $konfiguracjaMail,
                (string)$konto['email'],
                'Reset hasła do panelu CMS',
                $trescWiadomosci
            );
        }
    } catch (Throwable $e) {
        zapiszLogResetu($e);
    }

    header('Location: reset_hasla.php?wyslano=1', true, 303);
    exit;
}