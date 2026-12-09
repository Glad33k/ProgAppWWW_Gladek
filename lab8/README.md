# Sklep z piłkami — Laboratorium 8 (`sklep-pilkarski-v1.7`)

## Przebieg kontaktu i resetu hasła (projekt i obsługa błędów)

### 1. Formularz kontaktowy (`index.php?idp=kontakt` + `contact.php`)
1. **Wyświetlenie (`GET index.php?idp=kontakt`)**:
   - `index.php` pobiera opublikowaną podstronę `kontakt` (`status = 1`) przez publiczne połączenie PDO (`$pdo`) i wywołuje `PokazKontakt()`.
   - W sesji generowany jest token `$_SESSION['csrf_kontakt']` (`bin2hex(random_bytes(32))`).
   - Jeśli w adresie znajduje się parametr `wyslano=1` (po przekierowaniu `303`), wyświetlany jest komunikat potwierdzający przyjęcie wiadomości.
2. **Wysłanie (`POST index.php?idp=kontakt` -> `WyslijMailKontakt()`)**:
   - **Weryfikacja CSRF**: porównanie `$_POST['csrf_token']` z `$_SESSION['csrf_kontakt']` przez `hash_equals()`. Brak lub niezgodność -> **HTTP 403**.
   - **Limit czasowy w sesji**: sprawdzenie `$_SESSION['ostatnia_proba_kontakt']`. Jeśli od poprzedniej poprawnej wysyłki minęło mniej niż 30 sekund -> **HTTP 429**.
   - **Walidacja danych wejściowych**: odrzucenie wartości niebędących tekstami (np. tablic), przycięcie białych znaków (`trim()`), weryfikacja adresu e-mail (`FILTER_VALIDATE_EMAIL`), długości tematu (`3–120` znaków UTF-8) oraz treści (`10–2000` znaków UTF-8). Błąd walidacji -> **HTTP 400** oraz ponowne wyświetlenie formularza z wartościami zakodowanymi przez `htmlspecialchars()`.
   - **Wysyłka SMTP (`wyslijMailSmtp()`)**: `From` i `To` pobierane są z `cfg_mail.php`, adres nadawcy z formularza trafia wyłącznie do nagłówka `Reply-To`, temat klienta umieszczany jest w treści wiadomości UTF-8, a nagłówek wiadomości otrzymuje stały temat.
   - **Wynik SMTP**:
     - Sukces -> zapis znacznika czasu próby w sesji, przekierowanie **HTTP 303** na `index.php?idp=kontakt&wyslano=1` (wzorzec PRG — odświeżenie `F5` wykonuje `GET` bez ponownej wysyłki).
     - Awaria połączenia z serwerem SMTP -> zapis błędu w `logs/app.log` (bez treści wiadomości) i odpowiedź **HTTP 503** z ogólnym komunikatem.

### 2. Reset hasła administratora (`reset_hasla.php` + `contact.php` + `admin/admin.php`)
1. **Prośba o link (`GET` / `POST reset_hasla.php` -> `PrzypomnijHaslo()`)**:
   - Na stronie ustawiane są nagłówki `Cache-Control: no-store` oraz `Referrer-Policy: no-referrer`.
   - Przy `POST` sprawdzany jest token `$_SESSION['csrf_reset']` (**HTTP 403** przy błędzie), osobny 30-sekundowy limit w sesji `$_SESSION['ostatnia_proba_reset']` (**HTTP 429** przy zbyt szybkiej próbie) oraz poprawność formatu e-mail (**HTTP 400** przy błędzie).
   - Po przejściu walidacji system szuka konta w tabeli `admin_accounts` po kolumnie `email` przez połączenie `$pdoAuth`.
   - Jeśli konto istnieje: losowany jest 32-bajtowy token (`bin2hex(random_bytes(32))`), w bazie zapisywany jest jego skrót `SHA-256` (`reset_token_hash`) oraz termin ważności `UTC_TIMESTAMP() + 15 minut` (`reset_expires_at`), co nadpisuje ewentualny poprzedni kod. Na adres z konta wysyłany jest link `reset_hasla.php?token=KOD` (bez hasła w treści).
   - Zarówno dla znanego, jak i nieznanego adresu (oraz w przypadku awarii SMTP zapisywanej wyłącznie do `logs/app.log` bez treści i linku) następuje przekierowanie **HTTP 303** na `reset_hasla.php?wyslano=1`, a po `GET` wyświetlany jest zawsze ten sam komunikat: *„Jeśli adres należy do konta, sprawdź skrzynkę”* (ochrona przed enumeracją kont).
2. **Formularz nowego hasła (`GET reset_hasla.php?token=KOD`)**:
   - Weryfikowany jest format parametru `token` (dokładnie 64 znaki szesnastkowe) oraz istnienie rekordu w `admin_accounts` ze zgodnym `reset_token_hash` i `reset_expires_at > UTC_TIMESTAMP()`.
   - Żądanie `GET` nie modyfikuje bazy i nie zużywa linku. Wyświetla formularz z dwoma polami hasła wysyłany metodą `POST` na `reset_hasla.php` (bez tokenu w adresie URL).
   - Niepoprawny, zużyty lub wygasły token -> **HTTP 400**.
3. **Zapis nowego hasła i unieważnienie starych sesji (`POST reset_hasla.php`)**:
   - Sprawdzany jest token CSRF (**HTTP 403**), format kodu (64 znaki hex -> **HTTP 400**), zgodność obu pól hasła oraz długość hasła: minimum 12 znaków UTF-8 i maksimum 72 bajty (**HTTP 400**).
   - Wykonywane jest pojedyncze, atomowe zapytanie `UPDATE` w `admin_accounts`, które ustawia nowy `password_hash` (`PASSWORD_DEFAULT`), zeruje `reset_token_hash = NULL` i `reset_expires_at = NULL` oraz zwiększa `session_version = session_version + 1` pod warunkiem zgodności `reset_token_hash` i `reset_expires_at > UTC_TIMESTAMP()`.
   - Tylko `rowCount() === 1` oznacza sukces i przekierowuje **HTTP 303** do `admin/admin.php?msg=haslo_zmienione`. W przeciwnym razie zwracany jest kod **HTTP 400**.
   - Każde chronione żądanie w `admin/admin.php` porównuje `$_SESSION['admin_session_version']` z wartością w bazie. Zmiana `session_version` usuwa wyłącznie zmienne sesji panelu, odbierając dostęp starym sesjom CMS przy zachowaniu reszty danych sesji (np. wyboru produktu w `lab4.php`).

---

## Połączenia PDO i separacja uprawnień

1. **`$pdo` (`cfg.php`)** — połączenie części publicznej sklepu (`sklep_user`). Posiada wyłącznie uprawnienie `SELECT` do tabeli `moja_strona.page_list`. Odpowiada za odczyt opublikowanych podstron (`status = 1`) w `index.php` i `showpage.php`.
2. **`$pdoAdmin` (`admin/cfg_admin.php`)** — połączenie panelu administracyjnego treści (`sklep_admin`). Posiada uprawnienia `SELECT, INSERT, UPDATE, DELETE` do tabeli `moja_strona.page_list`. Odpowiada za przeglądanie, dodawanie, edycję i usuwanie podstron w `admin/admin.php`.
3. **`$pdoAuth` (`cfg_auth.php`)** — wydzielone połączenie uwierzytelniania i resetu hasła (`sklep_auth`). Posiada wyłącznie uprawnienia `SELECT, UPDATE` do tabeli `moja_strona.admin_accounts`. Odpowiada za logowanie, weryfikację `session_version` w `admin/admin.php` oraz generowanie i realizację tokenu resetu hasła w `reset_hasla.php`.

---

## Instrukcja odtworzenia środowiska

### 1. Uruchomienie serwera lokalnego i Mailpit
1. Skopiuj katalog `lab7` jako `C:\xampp\htdocs\lab8`.
2. W panelu sterowania XAMPP uruchom usługi **Apache** oraz **MySQL**.
3. W terminalu uruchom lokalny serwer testowy poczty **Mailpit** (bez przekazywania poczty na zewnątrz):
   ```bash
   mailpit --smtp 127.0.0.1:1025 --listen 127.0.0.1:8025