<?php
header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer');

    $czyHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $czyHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();

    if (!isset($_SESSION['csrf_reset']) || !is_string($_SESSION['csrf_reset']) || $_SESSION['csrf_reset'] === '') {
        $_SESSION['csrf_reset'] = bin2hex(random_bytes(32));
    }

    require_once __DIR__ . '/vendor/autoload.php';
    require_once __DIR__ . '/cfg_auth.php';
    require_once __DIR__ . '/cfg_mail.php';
    require_once __DIR__ . '/contact.php';

    function czyPoprawnyFormatTokenu($token): bool
    {
        return is_string($token) && preg_match('/^[0-9a-f]{64}$/', $token) === 1;
    }

    function czyTokenAktywnyWBazie(PDO $pdoAuth, string $token): bool
    {
        $stmt = $pdoAuth->prepare(
            'SELECT id
             FROM admin_accounts
             WHERE reset_token_hash = :token_hash
               AND reset_expires_at > UTC_TIMESTAMP()
             LIMIT 1'
        );
        $stmt->execute([':token_hash' => hash('sha256', $token)]);
        return $stmt->fetch(PDO::FETCH_ASSOC) !== false;
    }

    $widok = 'prosba';
    $kodStatusu = 200;
    $komunikatBledu = '';
    $komunikatSukcesu = '';
    $emailFormularza = '';
    $tokenResetu = '';

    try {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $akcjaPost = $_POST['akcja'] ?? 'przypomnij';

            if ($akcjaPost === 'ustaw_haslo') {
                $widok = 'nowe_haslo';
                $rawToken = $_POST['token'] ?? null;
                $tokenPost = $_POST['csrf_token'] ?? null;
                $tokenSesja = $_SESSION['csrf_reset'] ?? null;

                if (!is_string($tokenPost) || !is_string($tokenSesja) || $tokenSesja === '' || !hash_equals($tokenSesja, $tokenPost)) {
                    http_response_code(403);
                    $kodStatusu = 403;
                    $widok = 'blad_tokenu';
                    $komunikatBledu = 'Nieprawidłowy lub brakujący token CSRF.';
                } elseif (!czyPoprawnyFormatTokenu($rawToken) || !czyTokenAktywnyWBazie($pdoAuth, $rawToken)) {
                    http_response_code(400);
                    $kodStatusu = 400;
                    $widok = 'blad_tokenu';
                    $komunikatBledu = 'Link do resetu hasła jest nieprawidłowy, został już użyty lub wygasł.';
                } else {
                    $tokenResetu = $rawToken;
                    $haslo1 = $_POST['haslo'] ?? null;
                    $haslo2 = $_POST['haslo_powtorz'] ?? null;

                    if (!is_string($haslo1) || !is_string($haslo2)) {
                        http_response_code(400);
                        $kodStatusu = 400;
                        $komunikatBledu = 'Nieprawidłowy format danych hasła.';
                    } elseif (mb_strlen($haslo1, 'UTF-8') < 12) {
                        http_response_code(400);
                        $kodStatusu = 400;
                        $komunikatBledu = 'Nowe hasło musi mieć co najmniej 12 znaków.';
                    } elseif (strlen($haslo1) > 72) {
                        http_response_code(400);
                        $kodStatusu = 400;
                        $komunikatBledu = 'Nowe hasło może mieć maksymalnie 72 bajty.';
                    } elseif ($haslo1 !== $haslo2) {
                        http_response_code(400);
                        $kodStatusu = 400;
                        $komunikatBledu = 'Podane hasła nie są identyczne.';
                    } else {
                        $nowyHash = password_hash($haslo1, PASSWORD_DEFAULT);
                        $stmtUpdate = $pdoAuth->prepare(
                            'UPDATE admin_accounts
                             SET password_hash = :password_hash,
                                 reset_token_hash = NULL,
                                 reset_expires_at = NULL,
                                 session_version = session_version + 1
                             WHERE reset_token_hash = :token_hash
                               AND reset_expires_at > UTC_TIMESTAMP()'
                        );
                        $stmtUpdate->execute([
                            ':password_hash' => $nowyHash,
                            ':token_hash' => hash('sha256', $tokenResetu),
                        ]);

                        if ($stmtUpdate->rowCount() === 1) {
                            $_SESSION['csrf_reset'] = bin2hex(random_bytes(32));
                            header('Location: admin/admin.php?msg=haslo_zmienione', true, 303);
                            exit;
                        }

                        http_response_code(400);
                        $kodStatusu = 400;
                        $widok = 'blad_tokenu';
                        $komunikatBledu = 'Link do resetu hasła jest nieprawidłowy, został już użyty lub wygasł.';
                    }
                }
            } else {
                $wynikPrzypomnienia = PrzypomnijHaslo($pdoAuth, $konfiguracjaMail);
                $komunikatBledu = (string)($wynikPrzypomnienia['blad'] ?? '');
                $emailFormularza = (string)($wynikPrzypomnienia['wartosci']['email'] ?? '');
            }
        } else {
            if (isset($_GET['token'])) {
                $rawToken = $_GET['token'];
                // Samo otwarcie linku przez GET tylko weryfikuje format i ważność tokenu w bazie (SELECT),
                // bez jego usuwania. Dzięki temu przypadkowe podglądy linku (np. przez klienta poczty
                // lub ponowne odświeżenie formularza) nie unieważniają kodu — zużywa go dopiero POST
                // przez pojedyncze zapytanie UPDATE ustawiające reset_token_hash i reset_expires_at na NULL.
                if (czyPoprawnyFormatTokenu($rawToken) && czyTokenAktywnyWBazie($pdoAuth, $rawToken)) {
                    $widok = 'nowe_haslo';
                    $tokenResetu = $rawToken;
                } else {
                    http_response_code(400);
                    $kodStatusu = 400;
                    $widok = 'blad_tokenu';
                    $komunikatBledu = 'Link do resetu hasła jest nieprawidłowy, został już użyty lub wygasł.';
                }
            } elseif (isset($_GET['wyslano']) && $_GET['wyslano'] === '1') {
                $komunikatSukcesu = 'Jeśli adres należy do konta, sprawdź skrzynkę';
            }
        }
    } catch (Throwable $e) {
        zapiszLogResetu($e);
        http_response_code(500);
        $kodStatusu = 500;
        $widok = 'blad_serwera';
        $komunikatBledu = 'Wystąpił wewnętrzny błąd serwera.';
    }

    $csrfReset = htmlspecialchars($_SESSION['csrf_reset'], ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reset hasła - Panel CMS</title>
    <link rel="stylesheet" href="css/style.css">
    <script src="js/main.js" defer></script>
</head>
<body>
    <header>
        <div class="naglowek-gora">
            <h1>Reset hasła administratora</h1>
            <button type="button" id="przycisk-motyw" aria-pressed="false">Ciemny motyw</button>
        </div>
    </header>
    <main>
        <?php if ($widok === 'blad_serwera' || $widok === 'blad_tokenu'): ?>
            <section>
                <h2>Błąd <?php echo $kodStatusu; ?></h2>
                <p role="alert"><strong><?php echo htmlspecialchars($komunikatBledu, ENT_QUOTES, 'UTF-8'); ?></strong></p>
                <p><a href="reset_hasla.php">Wyślij nową prośbę o link</a> | <a href="admin/admin.php">Powrót do logowania</a></p>
            </section>
        <?php elseif ($widok === 'nowe_haslo'): ?>
            <section>
                <h2>Ustaw nowe hasło</h2>
                <?php if ($komunikatBledu !== ''): ?>
                    <p role="alert"><strong><?php echo htmlspecialchars($komunikatBledu, ENT_QUOTES, 'UTF-8'); ?></strong></p>
                <?php endif; ?>

                <form class="formularz-cms" method="post" action="reset_hasla.php">
                    <input type="hidden" name="akcja" value="ustaw_haslo">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrfReset; ?>">
                    <input type="hidden" name="token" value="<?php echo htmlspecialchars($tokenResetu, ENT_QUOTES, 'UTF-8'); ?>">

                    <label for="nowe-haslo">Nowe hasło (min. 12 znaków, maks. 72 bajty):</label>
                    <input type="password" id="nowe-haslo" name="haslo" minlength="12" required autocomplete="new-password">

                    <label for="powtorz-haslo">Powtórz nowe hasło:</label>
                    <input type="password" id="powtorz-haslo" name="haslo_powtorz" minlength="12" required autocomplete="new-password">

                    <div>
                        <button type="submit">Zapisz nowe hasło</button>
                        <a href="admin/admin.php">Anuluj</a>
                    </div>
                </form>
            </section>
        <?php else: ?>
            <section>
                <h2>Odzyskiwanie dostępu do panelu CMS</h2>

                <?php if ($komunikatSukcesu !== ''): ?>
                    <p role="status"><strong><?php echo htmlspecialchars($komunikatSukcesu, ENT_QUOTES, 'UTF-8'); ?></strong></p>
                <?php endif; ?>

                <?php if ($komunikatBledu !== ''): ?>
                    <p role="alert"><strong><?php echo htmlspecialchars($komunikatBledu, ENT_QUOTES, 'UTF-8'); ?></strong></p>
                <?php endif; ?>

                <form class="formularz-cms" method="post" action="reset_hasla.php">
                    <input type="hidden" name="akcja" value="przypomnij">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrfReset; ?>">

                    <label for="reset-email">Adres e-mail przypisany do konta:</label>
                    <input type="email" id="reset-email" name="email" value="<?php echo htmlspecialchars($emailFormularza, ENT_QUOTES, 'UTF-8'); ?>" required autocomplete="email">

                    <div>
                        <button type="submit">Wyślij link resetujący</button>
                        <a href="admin/admin.php">Powrót do logowania</a>
                    </div>
                </form>
            </section>
        <?php endif; ?>
    </main>
    <footer>
        <p>Identyfikator projektu: sklep-pilkarski-v1.8</p>
    </footer>
</body>
</html>