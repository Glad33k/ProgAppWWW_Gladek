<?php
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
    require_once dirname(__DIR__) . '/vendor/autoload.php';
    if (!isset($_SESSION['csrf_admin']) || !is_string($_SESSION['csrf_admin']) || $_SESSION['csrf_admin'] === '') {
        $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
    }

    function zapiszLogBledu(Throwable $e): void
    {
        $katalogLogow = dirname(__DIR__) . '/logs';
        if (!is_dir($katalogLogow)) {
            mkdir($katalogLogow, 0750, true);
        }
        $wpis = '[' . date('Y-m-d H:i:s') . '] [ADMIN] ' . get_class($e) . ': ' . $e->getMessage() . PHP_EOL;
        error_log($wpis, 3, $katalogLogow . '/app.log');
    }

    function wyczyscStanLogowaniaPanelu(): void
    {
        unset(
            $_SESSION['admin_zalogowany'],
            $_SESSION['admin_id'],
            $_SESSION['admin_session_version']
        );
    }

    /**
    * Sprawdza, czy administrator jest zalogowany i czy session_version w sesji zgadza się z bazą danych.
    *
    * Skutek uboczny: przy nieprawidłowych danych sesji lub niezgodnej wersji sesji czyści wyłącznie
    * stan logowania panelu (nie usuwa wyboru produktu z lab4.php) oraz generuje nowy token CSRF panelu.
    *
    * @param PDO $pdoAuth Połączenie PDO do tabeli admin_accounts.
    * @return bool Zwraca true, gdy sesja administratora jest aktywna i zgodna z bazą; w przeciwnym razie false.
    */
    function zweryfikujSesjeAdmina(PDO $pdoAuth): bool
    {
        if (!isset($_SESSION['admin_zalogowany']) || $_SESSION['admin_zalogowany'] !== true) {
        return false;
        }

        $adminId = $_SESSION['admin_id'] ?? null;
        $wersjaSesji = $_SESSION['admin_session_version'] ?? null;

        if (!is_int($adminId) || $adminId <= 0 || !is_int($wersjaSesji) || $wersjaSesji < 1) {
            wyczyscStanLogowaniaPanelu();
            $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
            return false;
        }

        $stmt = $pdoAuth->prepare('SELECT session_version FROM admin_accounts WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $adminId]);
        $konto = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($konto === false || (int)$konto['session_version'] !== $wersjaSesji) {
            wyczyscStanLogowaniaPanelu();
            $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
            return false;
        }

        return true;
    }

    function sprawdzCsrf(): bool
    {
        $token = $_POST['csrf_token'] ?? null;
        $sesja = $_SESSION['csrf_admin'] ?? null;
        return is_string($token) && is_string($sesja) && $sesja !== '' && hash_equals($sesja, $token);
    }

    function parsujDodatnieId($wartosc): ?int
    {
        if (!is_string($wartosc) || preg_match('/^[1-9][0-9]*$/', $wartosc) !== 1) {
            return null;
        }
        $id = filter_var($wartosc, FILTER_VALIDATE_INT);
        return ($id !== false && $id > 0) ? $id : null;
    }

    function oczyscHtml(string $html): string
    {
        $config = HTMLPurifier_Config::createDefault();
        $config->set('Core.Encoding', 'UTF-8');
        $config->set('Cache.DefinitionImpl', null);
        $config->set('HTML.Doctype', 'HTML 4.01 Transitional');
        $config->set('HTML.DefinitionID', 'sklep-cms-html');
        $config->set('HTML.DefinitionRev', 1);
        $config->set('Attr.EnableID', true);
        $config->set('Attr.AllowedFrameTargets', ['_blank', '_self']);
        $config->set('CSS.AllowedProperties', [
            'margin-top', 'margin-bottom', 'margin', 'padding',
            'min-height', 'border', 'color', 'font-weight', 'text-shadow'
        ]);
        $config->set('HTML.SafeIframe', true);
        $config->set('URI.SafeIframeRegexp', '%^https://www\.youtube\.com/embed/[a-zA-Z0-9_-]+(\?[a-zA-Z0-9_=&-]+)?$%');

        $config->set('HTML.Allowed', implode(',', [
            'section[id|class|style]',
            'article[id|class|style]',
            'div[id|class|style|role|aria-live|hidden]',
            'h2[id|class],h3[id|class],h4[id|class]',
            'p[id|class|style|hidden]',
            'span[id|class|style|role|hidden]',
            'strong,em,b,i,br',
            'ul[class],ol[class],li[class]',
            'a[href|title|target|rel|class]',
            'img[src|alt|width|height|class]',
            'table[class],caption,thead,tbody,tr,th[scope],td',
            'iframe[src|title|width|height|allowfullscreen]',
            'form[id|class|method|action]',
            'label[for|class]',
            'input[id|class|type|name|value|placeholder|required|min|max|step]',
            'select[id|class|name|required]',
            'option[value|selected]',
            'textarea[id|class|name|required|minlength|maxlength]',
            'button[id|class|type|aria-pressed]',
        ]));

        $def = $config->getHTMLDefinition(true);
        $def->addElement('section', 'Block', 'Flow', 'Common');
        $def->addElement('article', 'Block', 'Flow', 'Common');
        $def->addElement('form', 'Block', 'Flow', 'Common', [
            'action' => 'URI',
            'method' => 'Enum#get,post',
        ]);
        $def->addElement('label', 'Inline', 'Inline', 'Common', [
            'for' => 'CDATA',
        ]);
        $def->addElement('input', 'Inline', 'Empty', 'Common', [
            'type' => 'Enum#text,email,number,search,checkbox,radio,hidden',
            'name' => 'CDATA',
            'value' => 'CDATA',
            'placeholder' => 'CDATA',
            'required' => 'Bool',
            'min' => 'CDATA',
            'max' => 'CDATA',
            'step' => 'CDATA',
        ]);
        $def->addElement('select', 'Inline', 'Optional: option', 'Common', [
            'name' => 'CDATA',
            'required' => 'Bool',
        ]);
        $def->addElement('option', 'Inline', 'Inline', 'Common', [
            'value' => 'CDATA',
            'selected' => 'Bool',
        ]);
        $def->addElement('textarea', 'Inline', 'Inline', 'Common', [
            'name' => 'CDATA',
            'required' => 'Bool',
            'minlength' => 'Number',
            'maxlength' => 'Number',
        ]);
        $def->addElement('button', 'Inline', 'Inline', 'Common', [
            'type' => 'Enum#button,submit,reset',
            'aria-pressed' => 'Enum#true,false',
        ]);

        foreach (['div', 'p', 'span', 'section', 'article'] as $tag) {
            $def->addAttribute($tag, 'hidden', 'Bool');
            $def->addAttribute($tag, 'role', 'CDATA');
            $def->addAttribute($tag, 'aria-live', 'Enum#off,polite,assertive');
        }
        $def->addAttribute('iframe', 'allowfullscreen', 'Bool');

        $purifier = new HTMLPurifier($config);
        return $purifier->purify($html);
    }

    function walidujDanePodstrony(array $post, bool $wymagajAlias = false): array
    {
        $alias = null;
        if ($wymagajAlias) {
            $rawAlias = $post['alias'] ?? null;
            if (!is_string($rawAlias) || preg_match('/^[a-z0-9-]{1,20}$/', $rawAlias) !== 1) {
                return ['ok' => false, 'blad' => 'Alias musi składać się z 1–20 małych liter a-z, cyfr lub łączników.'];
            }
            $alias = $rawAlias;
        }

        $rawTytul = $post['page_title'] ?? null;
        $rawTresc = $post['page_content'] ?? null;
        $rawStatus = $post['status'] ?? null;

        if (!is_string($rawTytul) || !is_string($rawTresc)) {
            return ['ok' => false, 'blad' => 'Tytuł i treść muszą być tekstem.'];
        }

        $tytul = trim($rawTytul);
        $dlugoscTytulu = mb_strlen($tytul, 'UTF-8');
        if ($dlugoscTytulu < 1 || $dlugoscTytulu > 255) {
            return ['ok' => false, 'blad' => 'Tytuł musi mieć od 1 do 255 znaków.'];
        }

        if ($rawStatus === null) {
            $status = 0;
        } elseif (is_string($rawStatus) && $rawStatus === '1') {
            $status = 1;
        } else {
            return ['ok' => false, 'blad' => 'Nieprawidłowa wartość pola publikacji.'];
        }

        $czystaTresc = trim(oczyscHtml($rawTresc));
        $bajtyTresci = strlen($czystaTresc);
        if ($bajtyTresci < 1 || $bajtyTresci > 60000) {
            return ['ok' => false, 'blad' => 'Treść po oczyszczeniu musi być niepusta i mieścić się w 60 000 bajtów UTF-8.'];
        }

        return [
            'ok' => true,
            'alias' => $alias,
            'page_title' => $tytul,
            'page_content' => $czystaTresc,
            'status' => $status,
        ];
    }

    function FormularzLogowania(string $komunikatBledu = ''): void
    {
        $csrf = htmlspecialchars($_SESSION['csrf_admin'], ENT_QUOTES, 'UTF-8');
        ?>
        <section>
            <p><a href="../index.php">Wróć do sklepu</a></p>
            <h2>Logowanie do panelu CMS</h2>
            <?php if ($komunikatBledu !== ''): ?>
                <p role="alert"><strong><?php echo htmlspecialchars($komunikatBledu, ENT_QUOTES, 'UTF-8'); ?></strong></p>
            <?php endif; ?>

            <form class="formularz-cms" method="post" action="admin.php">
                <input type="hidden" name="akcja" value="zaloguj">
                <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">
                <label for="login">Login:</label>
                <input type="text" id="login" name="login" required autocomplete="username">
                <label for="haslo">Hasło:</label>
                <input type="password" id="haslo" name="haslo" required autocomplete="current-password">
                <div>
                    <button type="submit">Zaloguj</button>
                    <a href="../reset_hasla.php">Nie pamiętam hasła</a>
                </div>
            </form>
        </section>
        <?php
    }

    function ListaPodstron(PDO $pdo): void
    {
        $stmt = $pdo->query('SELECT id, alias, page_title, status FROM page_list ORDER BY id ASC');
        ?>
        <section>
            <h2>Lista podstron</h2>
            <p><a href="admin.php?akcja=dodaj">Nowa podstrona</a> | <a href="../index.php">Wróć do sklepu</a></p>
            <table class="tabela-cms">
                <thead>
                    <tr>
                        <th scope="col">ID</th>
                        <th scope="col">Alias</th>
                        <th scope="col">Tytuł</th>
                        <th scope="col">Status</th>
                        <th scope="col">Akcje</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($wiersz = $stmt->fetch(PDO::FETCH_ASSOC)): ?>
                        <?php
                        $id = (int)$wiersz['id'];
                        $alias = htmlspecialchars($wiersz['alias'], ENT_QUOTES, 'UTF-8');
                        $tytul = htmlspecialchars($wiersz['page_title'], ENT_QUOTES, 'UTF-8');
                        $status = ((int)$wiersz['status'] === 1) ? 'Opublikowana (1)' : 'Szkic (0)';
                        ?>
                        <tr>
                            <td><?php echo $id; ?></td>
                            <td><?php echo $alias; ?></td>
                            <td><?php echo $tytul; ?></td>
                            <td><?php echo $status; ?></td>
                            <td><a href="admin.php?akcja=edytuj&amp;id=<?php echo $id; ?>">Edytuj</a> | <a href="admin.php?akcja=usun&amp;id=<?php echo $id; ?>">Usuń</a></td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </section>
        <?php
    }

    function FormularzPodstrony(string $tryb, array $dane, string $komunikatBledu = ''): void
    {
        $czyDodawanie = ($tryb === 'dodaj');
        $csrf = htmlspecialchars($_SESSION['csrf_admin'], ENT_QUOTES, 'UTF-8');
        $alias = htmlspecialchars((string)($dane['alias'] ?? ''), ENT_QUOTES, 'UTF-8');
        $tytul = htmlspecialchars((string)($dane['page_title'] ?? ''), ENT_QUOTES, 'UTF-8');
        $tresc = htmlspecialchars((string)($dane['page_content'] ?? ''), ENT_QUOTES, 'UTF-8');
        $status = (int)($dane['status'] ?? 0);
        ?>
        <section>
            <h2><?php echo $czyDodawanie ? 'Dodaj nową podstronę' : 'Edytuj podstronę (ID: ' . (int)$dane['id'] . ')'; ?></h2>
            <?php if ($komunikatBledu !== ''): ?>
                <p role="alert"><strong><?php echo htmlspecialchars($komunikatBledu, ENT_QUOTES, 'UTF-8'); ?></strong></p>
            <?php endif; ?>

            <form class="formularz-cms" method="post" action="admin.php">
                <input type="hidden" name="akcja" value="<?php echo $czyDodawanie ? 'dodaj' : 'edytuj'; ?>">
                <?php if (!$czyDodawanie): ?>
                    <input type="hidden" name="id" value="<?php echo (int)$dane['id']; ?>">
                <?php endif; ?>
                <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">

                <?php if ($czyDodawanie): ?>
                    <label for="pole-alias">Alias (1–20 znaków: a-z, 0-9, -):</label>
                    <input type="text" id="pole-alias" name="alias" value="<?php echo $alias; ?>" maxlength="20" pattern="[a-z0-9-]{1,20}" required>
                <?php else: ?>
                    <p>Alias: <strong><?php echo $alias; ?></strong></p>
                <?php endif; ?>

                <label for="pole-tytul">Tytuł podstrony:</label>
                <input type="text" id="pole-tytul" name="page_title" value="<?php echo $tytul; ?>" maxlength="255" required>

                <label for="pole-tresc">Treść HTML:</label>
                <textarea id="pole-tresc" name="page_content" required><?php echo $tresc; ?></textarea>

                <div class="pole-checkbox">
                    <input type="checkbox" id="pole-status" name="status" value="1" <?php if ($status === 1) echo 'checked'; ?>>
                    <label for="pole-status">Opublikowana</label>
                </div>

                <div>
                    <button type="submit"><?php echo $czyDodawanie ? 'Dodaj podstronę' : 'Zapisz zmiany'; ?></button>
                    <a href="admin.php">Anuluj</a>
                </div>
            </form>
        </section>
        <?php
    }

    function DodajNowaPodstrone(?array $daneNadpisane = null, string $komunikatBledu = ''): void
    {
        $dane = [
            'alias' => $daneNadpisane['alias'] ?? '',
            'page_title' => $daneNadpisane['page_title'] ?? '',
            'page_content' => $daneNadpisane['page_content'] ?? '',
            'status' => $daneNadpisane['status'] ?? 0,
        ];

        FormularzPodstrony('dodaj', $dane, $komunikatBledu);
    }

    function EdytujPodstrone(PDO $pdo, int $id, ?array $daneNadpisane = null, string $komunikatBledu = ''): bool
    {
        $stmt = $pdo->prepare('SELECT id, alias, page_title, page_content, status FROM page_list WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $rekord = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($rekord === false) {
            return false;
        }

        if ($daneNadpisane !== null) {
            $rekord['page_title'] = $daneNadpisane['page_title'];
            $rekord['page_content'] = $daneNadpisane['page_content'];
            $rekord['status'] = $daneNadpisane['status'];
        }

        FormularzPodstrony('edytuj', $rekord, $komunikatBledu);
        return true;
    }

    function UsunPodstrone(PDO $pdo, int $id, string $komunikatBledu = ''): bool
    {
        $stmt = $pdo->prepare('SELECT id, alias, page_title FROM page_list WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $rekord = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($rekord === false) {
            return false;
        }

        $csrf = htmlspecialchars($_SESSION['csrf_admin'], ENT_QUOTES, 'UTF-8');
        $alias = htmlspecialchars($rekord['alias'], ENT_QUOTES, 'UTF-8');
        $tytul = htmlspecialchars($rekord['page_title'], ENT_QUOTES, 'UTF-8');
        ?>
        <section>
            <h2>Usuń podstronę (ID: <?php echo (int)$rekord['id']; ?>)</h2>
            <?php if ($komunikatBledu !== ''): ?>
                <p role="alert"><strong><?php echo htmlspecialchars($komunikatBledu, ENT_QUOTES, 'UTF-8'); ?></strong></p>
            <?php endif; ?>

            <form class="formularz-cms" method="post" action="admin.php">
                <input type="hidden" name="akcja" value="usun">
                <input type="hidden" name="id" value="<?php echo (int)$rekord['id']; ?>">
                <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">

                <p>Czy na pewno chcesz usunąć podstronę <strong><?php echo $tytul; ?></strong> (ID: <strong><?php echo (int)$rekord['id']; ?></strong>, alias: <strong><?php echo $alias; ?></strong>)?</p>

                <div>
                    <button type="submit">Usuń podstronę</button>
                    <a href="admin.php">Anuluj</a>
                </div>
            </form>
        </section>
        <?php
        return true;
    }

    $kodStatusu = 200;
    $komunikatBledu = '';
    $komunikatSukcesu = '';
    $pdoAdmin = null;
    $pdoAuth = null;
    $dozwoloneAkcje = ['lista', 'dodaj', 'edytuj', 'usun'];
    $akcja = 'lista';
    $idEdycji = null;
    $idUsuwania = null;
    $daneFormularzaEdycji = null;
    $daneFormularzaDodawania = null;
    $czySesjaAktywna = false;

    if (isset($_GET['msg']) && is_string($_GET['msg'])) {
        if ($_GET['msg'] === 'zalogowano') {
            $komunikatSukcesu = 'Zalogowano do panelu administratora.';
        } elseif ($_GET['msg'] === 'wylogowano') {
            $komunikatSukcesu = 'Wylogowano z panelu administratora.';
        } elseif ($_GET['msg'] === 'dodano') {
            $komunikatSukcesu = 'Dodano nową podstronę.';
        } elseif ($_GET['msg'] === 'zapisano') {
            $komunikatSukcesu = 'Zapisano zmiany w podstronie.';
        } elseif ($_GET['msg'] === 'usunieto') {
            $komunikatSukcesu = 'Usunięto podstronę.';
        } elseif ($_GET['msg'] === 'haslo_zmienione') {
            $komunikatSukcesu = 'Hasło zostało zmienione. Zaloguj się nowym hasłem.';
        }
    }

    try {
        require_once __DIR__ . '/cfg_admin.php';
        require_once dirname(__DIR__) . '/cfg_auth.php';

        $czySesjaAktywna = zweryfikujSesjeAdmina($pdoAuth);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!sprawdzCsrf()) {
                http_response_code(403);
                $kodStatusu = 403;
                $komunikatBledu = 'Nieprawidłowy lub brakujący token CSRF.';
            } else {
                $akcjaPost = $_POST['akcja'] ?? null;
                if ($akcjaPost === 'zaloguj') {
                    $loginPost = $_POST['login'] ?? null;
                    $hasloPost = $_POST['haslo'] ?? null;
                    if (!is_string($loginPost) || !is_string($hasloPost)) {
                        http_response_code(400);
                        $kodStatusu = 400;
                        $komunikatBledu = 'Nieprawidłowy typ danych logowania.';
                    } else {
                        $loginPost = trim($loginPost);
                        $konto = false;
                        if ($loginPost !== '') {
                            $stmtLogin = $pdoAuth->prepare('SELECT id, login, password_hash, session_version FROM admin_accounts WHERE login = :login LIMIT 1');
                            $stmtLogin->execute([':login' => $loginPost]);
                            $konto = $stmtLogin->fetch(PDO::FETCH_ASSOC);
                        }

                        if ($konto !== false && password_verify($hasloPost, $konto['password_hash'])) {
                            session_regenerate_id(true);
                            $_SESSION['admin_zalogowany'] = true;
                            $_SESSION['admin_id'] = (int)$konto['id'];
                            $_SESSION['admin_session_version'] = (int)$konto['session_version'];
                            $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
                            header('Location: admin.php?msg=zalogowano', true, 303);
                            exit;
                        } else {
                            http_response_code(401);
                            $komunikatBledu = 'Nieprawidłowy login lub hasło.';
                        }
                    }
                } elseif ($akcjaPost === 'wyloguj') {
                    wyczyscStanLogowaniaPanelu();
                    unset($_SESSION['csrf_admin']);
                    session_regenerate_id(true);
                    $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
                    header('Location: admin.php?msg=wylogowano', true, 303);
                    exit;
                } elseif (!zweryfikujSesjeAdmina($pdoAuth)) {
                    $czySesjaAktywna = false;
                    http_response_code(403);
                    $kodStatusu = 403;
                    $komunikatBledu = 'Brak uprawnień do wykonania tej operacji.';
                } elseif ($akcjaPost === 'edytuj') {
                    $akcja = 'edytuj';
                    $idEdycji = parsujDodatnieId($_POST['id'] ?? null);
                    if ($idEdycji === null) {
                        http_response_code(400);
                        $kodStatusu = 400;
                        $komunikatBledu = 'Nieprawidłowy identyfikator podstrony.';
                    } else {
                        $stmtSprawdz = $pdoAdmin->prepare('SELECT id, alias FROM page_list WHERE id = :id LIMIT 1');
                        $stmtSprawdz->execute([':id' => $idEdycji]);
                        $istniejacy = $stmtSprawdz->fetch(PDO::FETCH_ASSOC);

                        if ($istniejacy === false) {
                            http_response_code(404);
                            $kodStatusu = 404;
                            $komunikatBledu = 'Nie znaleziono podstrony o podanym ID.';
                        } else {
                            $walidacja = walidujDanePodstrony($_POST);
                            $daneFormularzaEdycji = [
                                'page_title' => is_string($_POST['page_title'] ?? null) ? $_POST['page_title'] : '',
                                'page_content' => is_string($_POST['page_content'] ?? null) ? $_POST['page_content'] : '',
                                'status' => (isset($_POST['status']) && $_POST['status'] === '1') ? 1 : 0,
                            ];

                            if (!$walidacja['ok']) {
                                http_response_code(400);
                                $kodStatusu = 400;
                                $komunikatBledu = $walidacja['blad'];
                            } elseif ($istniejacy['alias'] === 'glowna' && $walidacja['status'] === 0) {
                                http_response_code(409);
                                $kodStatusu = 409;
                                $komunikatBledu = 'Strony głównej (glowna) nie wolno wyłączać.';
                            } else {
                                $stmtUpdate = $pdoAdmin->prepare(
                                    'UPDATE page_list SET page_title = :page_title, page_content = :page_content, status = :status WHERE id = :id'
                                );
                                $stmtUpdate->execute([
                                    ':page_title' => $walidacja['page_title'],
                                    ':page_content' => $walidacja['page_content'],
                                    ':status' => $walidacja['status'],
                                    ':id' => $idEdycji,
                                ]);

                                header('Location: admin.php?msg=zapisano', true, 303);
                                exit;
                            }
                        }
                    }
                } elseif ($akcjaPost === 'dodaj') {
                    $akcja = 'dodaj';
                    $walidacja = walidujDanePodstrony($_POST, true);
                    $daneFormularzaDodawania = [
                        'alias' => is_string($_POST['alias'] ?? null) ? $_POST['alias'] : '',
                        'page_title' => is_string($_POST['page_title'] ?? null) ? $_POST['page_title'] : '',
                        'page_content' => is_string($_POST['page_content'] ?? null) ? $_POST['page_content'] : '',
                        'status' => (isset($_POST['status']) && $_POST['status'] === '1') ? 1 : 0,
                    ];

                    if (!$walidacja['ok']) {
                        http_response_code(400);
                        $kodStatusu = 400;
                        $komunikatBledu = $walidacja['blad'];
                    } else {
                        try {
                            $stmtInsert = $pdoAdmin->prepare(
                                'INSERT INTO page_list (alias, page_title, page_content, status) VALUES (:alias, :page_title, :page_content, :status)'
                            );
                            $stmtInsert->execute([
                                ':alias' => $walidacja['alias'],
                                ':page_title' => $walidacja['page_title'],
                                ':page_content' => $walidacja['page_content'],
                                ':status' => $walidacja['status'],
                            ]);

                            header('Location: admin.php?msg=dodano', true, 303);
                            exit;
                        } catch (PDOException $e) {
                            if ($e->getCode() === '23000' || (($e->errorInfo[1] ?? null) === 1062)) {
                                http_response_code(409);
                                $kodStatusu = 409;
                                $komunikatBledu = 'Podstrona o podanym aliasie już istnieje.';
                            } else {
                                throw $e;
                            }
                        }
                    }
                } elseif ($akcjaPost === 'usun') {
                    $akcja = 'usun';
                    $idUsuwania = parsujDodatnieId($_POST['id'] ?? null);
                    if ($idUsuwania === null) {
                        http_response_code(400);
                        $kodStatusu = 400;
                        $komunikatBledu = 'Nieprawidłowy identyfikator podstrony.';
                    } else {
                        $stmtSprawdz = $pdoAdmin->prepare('SELECT id, alias FROM page_list WHERE id = :id LIMIT 1');
                        $stmtSprawdz->execute([':id' => $idUsuwania]);
                        $istniejacy = $stmtSprawdz->fetch(PDO::FETCH_ASSOC);

                        if ($istniejacy === false) {
                            http_response_code(404);
                            $kodStatusu = 404;
                            $komunikatBledu = 'Nie znaleziono podstrony o podanym ID.';
                        } elseif ($istniejacy['alias'] === 'glowna') {
                            http_response_code(409);
                            $kodStatusu = 409;
                            $komunikatBledu = 'Strony głównej (glowna) nie wolno usuwać.';
                        } else {
                            $stmtDelete = $pdoAdmin->prepare('DELETE FROM page_list WHERE id = :id');
                            $stmtDelete->execute([':id' => $idUsuwania]);

                            header('Location: admin.php?msg=usunieto', true, 303);
                            exit;
                        }
                    }
                }
            }
        } else {
            if (isset($_GET['akcja'])) {
                if (is_string($_GET['akcja']) && in_array($_GET['akcja'], $dozwoloneAkcje, true)) {
                    $akcja = $_GET['akcja'];
                } else {
                    http_response_code(400);
                    $kodStatusu = 400;
                    $komunikatBledu = 'Nieznana akcja.';
                }
            }
            if ($kodStatusu === 200 && $czySesjaAktywna && $akcja === 'edytuj') {
                $idEdycji = parsujDodatnieId($_GET['id'] ?? null);
                if ($idEdycji === null) {
                    http_response_code(400);
                    $kodStatusu = 400;
                    $komunikatBledu = 'Nieprawidłowy identyfikator podstrony.';
                } else {
                    $stmtIstnieje = $pdoAdmin->prepare('SELECT id FROM page_list WHERE id = :id LIMIT 1');
                    $stmtIstnieje->execute([':id' => $idEdycji]);
                    if ($stmtIstnieje->fetch(PDO::FETCH_ASSOC) === false) {
                        http_response_code(404);
                        $kodStatusu = 404;
                        $komunikatBledu = 'Nie znaleziono podstrony o podanym ID.';
                    }
                }
            }
            if ($kodStatusu === 200 && $czySesjaAktywna && $akcja === 'usun') {
                $idUsuwania = parsujDodatnieId($_GET['id'] ?? null);
                if ($idUsuwania === null) {
                    http_response_code(400);
                    $kodStatusu = 400;
                    $komunikatBledu = 'Nieprawidłowy identyfikator podstrony.';
                } else {
                    $stmtIstnieje = $pdoAdmin->prepare('SELECT id FROM page_list WHERE id = :id LIMIT 1');
                    $stmtIstnieje->execute([':id' => $idUsuwania]);
                    if ($stmtIstnieje->fetch(PDO::FETCH_ASSOC) === false) {
                        http_response_code(404);
                        $kodStatusu = 404;
                        $komunikatBledu = 'Nie znaleziono podstrony o podanym ID.';
                    }
                }
            }
        }
    } catch (Throwable $e) {
        zapiszLogBledu($e);
        http_response_code(500);
        $kodStatusu = 500;
        $komunikatBledu = 'Wystąpił wewnętrzny błąd serwera.';
        $czySesjaAktywna = false;
    }
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Panel CMS - Sklep z piłkami</title>
    <link rel="stylesheet" href="../css/style.css">
    <script src="../js/main.js" defer></script>
</head>
<body>
    <header>
        <div class="naglowek-gora">
            <h1>Panel CMS</h1>
            <button type="button" id="przycisk-motyw" aria-pressed="false">Ciemny motyw</button>
        </div>
        <?php if ($czySesjaAktywna && $kodStatusu !== 500): ?>
            <div class="nawigacja">
                <nav>
                    <ul>
                        <li><a href="admin.php">Lista podstron</a></li>
                        <li><a href="../index.php">Wróć do sklepu</a></li>
                    </ul>
                </nav>
                <form method="post" action="admin.php">
                    <input type="hidden" name="akcja" value="wyloguj">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_admin'], ENT_QUOTES, 'UTF-8'); ?>">
                    <button type="submit">Wyloguj</button>
                </form>
            </div>
        <?php endif; ?>
    </header>
    <main>
        <?php if ($komunikatSukcesu !== ''): ?>
            <p role="status"><strong><?php echo htmlspecialchars($komunikatSukcesu, ENT_QUOTES, 'UTF-8'); ?></strong></p>
        <?php endif; ?>

        <?php if ($kodStatusu === 500 || $kodStatusu === 403 || $kodStatusu === 404 || ($kodStatusu === 400 && $idEdycji === null && $akcja !== 'dodaj')): ?>
            <section>
                <h2>Błąd <?php echo $kodStatusu; ?></h2>
                <p role="alert"><?php echo htmlspecialchars($komunikatBledu, ENT_QUOTES, 'UTF-8'); ?></p>
                <p><a href="admin.php">Powrót do panelu</a> | <a href="../index.php">Wróć do sklepu</a></p>
            </section>
        <?php elseif (!$czySesjaAktywna): ?>
            <?php FormularzLogowania($komunikatBledu); ?>
        <?php else: ?>
            <?php
                try {
                    switch ($akcja) {
                        case 'lista':
                        default:
                            ListaPodstron($pdoAdmin);
                            break;
                        case 'dodaj':
                            DodajNowaPodstrone($daneFormularzaDodawania, $komunikatBledu);
                            break;
                        case 'edytuj':
                            EdytujPodstrone($pdoAdmin, $idEdycji, $daneFormularzaEdycji, $komunikatBledu);
                            break;
                        case 'usun':
                            UsunPodstrone($pdoAdmin, $idUsuwania, $komunikatBledu);
                            break;
                    }
                } catch (Throwable $e) {
                    zapiszLogBledu($e);
                    http_response_code(500);
                    echo '<p role="alert">Wystąpił błąd serwera.</p>';
                }
            ?>
        <?php endif; ?>
    </main>
    <footer>
        <p>Identyfikator projektu: sklep-pilkarski-v1.8</p>
    </footer>
</body>
</html>