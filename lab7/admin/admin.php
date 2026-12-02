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
    if(!isset($_SESSION['csrf_admin']) || !is_string($_SESSION['csrf_admin']) || $_SESSION['csrf_admin'] === ''){
        $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
    }
    function zapiszLogBledu(Throwable $e): void
    {
        $katalogLogow = dirname(__DIR__) . '/logs';
        if (!is_dir($katalogLogow)){
            mkdir($katalogLogow, 0750,true);
        }
        $wpis = '[' . date('Y-m-d H:i:s') . '] [ADMIN] ' . get_class($e) . ': ' . $e->getMessage() . PHP_EOL;
        error_log($wpis,3,$katalogLogow . '/app.log');
    }

    function czyZalogowany(): bool
    {
        return isset($_SESSION['admin_zalogowany']) && $_SESSION['admin_zalogowany'] === true;
    }

    function sprawdzCsrf(): bool{
        $token = $_POST['csrf_token'] ?? null;
        $sesja = $_SESSION['csrf_admin'] ?? null;
        return is_string($token) && is_string($sesja) && $sesja !== '' && hash_equals($sesja, $token);
    }

    function FormularzLogowania(string $komunikatBledu = ''): void {
        $csrf = htmlspecialchars($_SESSION['csrf_admin'],ENT_QUOTES, 'UTF-8');
        ?>
        <section>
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
                    <a href="../index.php">Wróć do sklepu </a>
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
        <p><a href="admin.php?akcja=dodaj">Nowa podstrona</a> | <a href="../index.php">Wróć do sklepu </a> </p>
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
                <?php while ($wiersz = $stmt->fetch(PDO::FETCH_ASSOC)):?>
                    <?php
                    $id=(int)$wiersz['id'];
                    $alias = htmlspecialchars($wiersz['alias'],ENT_QUOTES,'UTF-8');
                    $tytul = htmlspecialchars($wiersz['page_title'],ENT_QUOTES,'UTF-8');
                    $status = ((int)$wiersz['status']===1) ? 'Opublikowana (1)' : 'Szkic (0)'; ?>
                    <tr>
                        <td><?php echo $id;?></td>
                        <td><?php echo $alias;?></td>
                        <td><?php echo $tytul;?></td>
                        <td><?php echo $status;?></td>
                        <td> <a href="admin.php?akcja=edytuj&amp;id=<?php echo $id; ?>">Edytuj</a> | <a href="admin.php?akcja=usun&amp;id=<?php echo $id; ?>">Usuń</a></td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
                </table>
                </section>
                <?php
}
$kodStatusu = 200;
$komunikatBledu = '';
$komunikatSukcesu = '';
$pdoAdmin = null;
$adminLogin = '';
$adminPassHash = '';
$dozwoloneAkcje = ['lista', 'dodaj', 'edytuj', 'usun'];
$akcja = 'lista';

if (isset($_GET['msg']) && is_string($_GET['msg'])) {
    if ($_GET['msg'] === 'zalogowano') {
        $komunikatSukcesu = 'Zalogowano do panelu administratora.';
    } elseif ($_GET['msg'] === 'wylogowano') {
        $komunikatSukcesu = 'Wylogowano z panelu administratora.';
    }
}    

try {
    require_once __DIR__ . '/cfg_admin.php';
    if($_SERVER['REQUEST_METHOD'] === 'POST'){
        if(!sprawdzCsrf()){
            http_response_code(403);
            $kodStatusu=403;
            $komunikatBledu ='Nieprawidłowy lub brakujący token CSRF.';
        } else{
            $akcjaPost = $_POST['akcja'] ?? null;
            if ($akcjaPost ==='zaloguj'){
                $loginPost = $_POST['login'] ?? null;
                $hasloPost = $_POST['haslo'] ?? null;
                if(!is_string($loginPost) || !is_string($hasloPost)){
                    http_response_code(400);
                    $kodStatusu =400;
                    $komunikatBledu = 'Nieprawidłowy typ danych logowania.';
                } else{
                    $loginPost=trim($loginPost);
                    if(
                        $loginPost!== '' && $adminPassHash !=='' && hash_equals($adminLogin,$loginPost) && password_verify($hasloPost, $adminPassHash)){
                            session_regenerate_id(true);
                            $_SESSION['admin_zalogowany'] = true;
                            $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
                            header('Location: admin.php?msg=zalogowano',true,303);
                            exit;
                        } else{
                            http_response_code(401);
                            $komunikatBledu='Nieprawidłowy login lub hasło';
                        }
                    
                }
            } elseif ($akcjaPost==='wyloguj'){
                unset($_SESSION['admin_zalogowany'], $_SESSION['csrf_admin']);
                session_regenerate_id(true);
                $_SESSION['csrf_admin']= bin2hex(random_bytes(32));
                header('Location: admin.php?msg=wylogowano',true,303);
                exit;
                } elseif(!czyZalogowany()){
                    http_response_code(403);
                    $kodStatusu =403;
                    $komunikatBledu = 'Brak uprawnień do wykonania tej operacji.';
                }
        }
    }else{
        if(isset($_GET['akcja'])){
            if(is_string($_GET['akcja']) && in_array($_GET['akcja'],$dozwoloneAkcje,true)){
                $akcja=$_GET['akcja'];
            }else{
                http_response_code(400);
                $kodStatusu=400;
                $komunikatBledu="Nieznana akcja";
            }
        }
    }
} catch (Throwable $e){
    zapiszLogBledu($e);
    http_response_code(500);
    $kodStatusu=500;
    $komunikatBledu = 'Wystąpił wewnętrzny błąd serwera.';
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
        <?php if (czyZalogowany() && $kodStatusu !== 500): ?>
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

        <?php if ($kodStatusu === 500 || $kodStatusu === 403 || $kodStatusu === 400): ?>
            <section>
                <h2>Błąd <?php echo $kodStatusu; ?></h2>
                <p role="alert"><?php echo htmlspecialchars($komunikatBledu, ENT_QUOTES, 'UTF-8'); ?></p>
                <p><a href="admin.php">Powrót do panelu</a> | <a href="../index.php">Wróć do sklepu</a></p>
            </section>
        <?php elseif (!czyZalogowany()): ?>
            <?php FormularzLogowania($komunikatBledu); ?>
        <?php else: ?>
            <?php
                try{
                    switch($akcja){
                        case 'lista':
                            default:
                            ListaPodstron($pdoAdmin);
                            break;
                    }
                } catch (Throwable $e){
                    zapiszLogBledu($e);
                    http_response_code(500);
                    echo '<p role="alert">Wystąpił błąd serwera. </p>';
                }
                ?>
        <?php endif; ?>
    </main>
    <footer>
        <p>Identyfikator projektu: sklep-pilkarski-v1.6</p>
    </footer>
</body>
</html>