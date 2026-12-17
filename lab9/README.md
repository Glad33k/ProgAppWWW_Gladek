# Sklep z piłkami (`sklep-pilkarski-v1.8`) - Laboratorium 9

Rozbudowa systemu CMS o obsługę poczty SMTP (`PHPMailer` + `Mailpit`), publiczny formularz kontaktowy z ochroną CSRF i limitem wysyłki, przeniesienie konta administratora do bazy danych z rozdzieleniem uprawnień PDO oraz bezpieczny, jednorazowy reset hasła przez link.

---

## 1. Uruchomienie środowiska i serwera pocztowego Mailpit

1. W **XAMPP Control Panel** uruchom usługi **Apache** oraz **MySQL**.
2. Uruchom lokalny serwer testowy poczty **Mailpit** (`mailpit.exe`):
   - Serwer SMTP nasłuchuje pod adresem `127.0.0.1:1025` (bez uwierzytelniania i bez TLS).
   - Interfejs WWW do podglądu odebranych wiadomości dostępny jest pod adresem `http://127.0.0.1:8025`.
   ```bash
   mailpit --smtp 127.0.0.1:1025 --listen 127.0.0.1:8025
   ```
---

## 2. Instalacja zależności (Composer)

W katalogu głównym projektu (`lab9/`) zainstaluj biblioteki zdefiniowane w `composer.json` i `composer.lock` (`phpmailer/phpmailer` oraz `ezyang/htmlpurifier`):

```bash
composer install
```

*(Lokalny skrypt `vendor/jquery-4.0.0.min.js` pozostaje w repozytorium niezależnie od katalogu pakietów Composera).*

---

## 3. Odtworzenie bazy danych i plików konfiguracyjnych

1. W **phpMyAdmin** utwórz bazę danych **`moja_strona_lab9`** z kodowaniem `utf8mb4_unicode_ci`.
2. Zaimportuj kolejno trzy skrypty SQL z katalogu `sql/`:
   - `sql/schema.sql` - tworzy tabelę `page_list` wraz z kluczem głównym i unikalnym indeksem na `alias`.
   - `sql/seed.sql` - wypełnia tabelę `page_list` podstronami startowymi (w tym opublikowaną stroną `kontakt` ze statusem `1` oraz przykładowym szkicem ze statusem `0`).
   - `sql/08_admin.sql` - tworzy tabelę `admin_accounts` w kodowaniu `utf8mb4` (pola resetu `reset_token_hash` i `reset_expires_at` dopuszczają `NULL`).
3. Utwórz w MySQL trzech dedykowanych użytkowników zgodnie z zasadą najmniejszych uprawnień:
   - `sklep_user` - wyłącznie `SELECT` na `moja_strona_lab9.page_list`
   - `sklep_admin` - `SELECT, INSERT, UPDATE, DELETE` na `moja_strona_lab9.page_list`
   - `sklep_auth` - wyłącznie `SELECT, UPDATE` na `moja_strona_lab9.admin_accounts`
4. Skopiuj szablony konfiguracyjne i uzupełnij lokalne dane dostępowe (pliki docelowe są wykluczone z repozytorium w `.gitignore`):
   - `cfg.example.php` -> `cfg.php`
   - `cfg_mail.example.php` -> `cfg_mail.php`
   - `cfg_auth.example.php` -> `cfg_auth.php`
   - `admin/cfg_admin.example.php` -> `admin/cfg_admin.php`

---

## 4. Założenie konta administratora w bazie danych

1. Wygeneruj lokalnie skrót wybranego hasła w terminalu PHP (nie zapisuj wygenerowanego skrótu w repozytorium):
   ```bash
   php -r "echo password_hash('WYBRANE_HASLO_ADMINA', PASSWORD_DEFAULT) . PHP_EOL;"
   ```
2. Dodaj rekord administratora do tabeli `admin_accounts`, podstawiając wygenerowany skrót:
   ```sql
   INSERT INTO admin_accounts (login, email, password_hash)
   VALUES ('admin', 'admin@sklep.test', '<WYGENEROWANY_SKROT_HASLA>');
   ```

---

## 5. Połączenia PDO, wspólna funkcja SMTP i jednorazowość linku

### Rozdzielenie połączeń PDO
* **`$pdo` (`cfg.php`, użytkownik `sklep_user`)** - odczytuje opublikowane podstrony (`SELECT` na `page_list` gdzie `status = 1`) w publicznej części serwisu (`index.php`, `showpage.php`). * **`$pdoAdmin` (`admin/cfg_admin.php`, użytkownik `sklep_admin`)** - zarządza treścią podstron (`SELECT, INSERT, UPDATE, DELETE` na `page_list`) w panelu CMS (`admin/admin.php`).
* **`$pdoAuth` (`cfg_auth.php`, użytkownik `sklep_auth`)** - obsługuje wyłącznie konto administratora, weryfikację `session_version` oraz proces resetu hasła (`SELECT, UPDATE` na `admin_accounts` w `admin/admin.php`, `contact.php` oraz `reset_hasla.php`).  
### Wspólna wysyłka SMTP i jednorazowy reset hasła 
* **`wyslijMailSmtp()` (`contact.php`)** - wspólna funkcja wysyłająca wiadomości tekstowe UTF-8 przez PHPMailer i lokalny serwer SMTP z konfiguracji `cfg_mail.php`, wykorzystywana przez formularz kontaktowy (`WyslijMailKontakt()`), przypomnienie hasła (`PrzypomnijHaslo()`) oraz gotowa do użycia w kolejnych powiadomieniach sklepu. 
* **Jednorazowe użycie linku (`reset_hasla.php`)** - wejście metodą `GET` jedynie sprawdza ważność skrótu SHA-256 bez jego zużycia. Dopiero wysłanie formularza `POST` wykonuje pojedyncze zapytanie `UPDATE` na `$pdoAuth`, które jednocześnie zapisuje nowy `password_hash`, zeruje `reset_token_hash = NULL` i `reset_expires_at = NULL` oraz zwiększa `session_version` o `1` pod warunkiem `WHERE reset_token_hash = :token_hash AND reset_expires_at > UTC_TIMESTAMP()`. Sprawdzenie `$stmtUpdate->rowCount() === 1` gwarantuje, że wyłącznie pierwsze żądanie zakończy się sukcesem (`303`), a każda kolejna próba zwróci `400`.

---

## 6. Wyniki prób przed zmianami (stan wyjściowy - lab9)

| Próba | Kroki wykonania | Oczekiwany wynik | Wynik przed zmianami | Różnica i przyczyna |
| :--- | :--- | :--- | :--- | :--- |
| **Widoki i katalog** | Otwarcie strony głównej, podstrony Filmy, test AJAX (`status.php`), wejście na nieznany alias (`?idp=nieistnieje`), filtrowanie i zapis wyboru w `lab4.php`. | Strona główna, Filmy, style i AJAX do `status.php` działają. Nieznany alias daje `404`. Katalog filtruje produkty i zapamiętuje wybór. | Zgodny z oczekiwanym (`status.php` zwraca `PHP działa`, nieznany alias daje `404`, katalog filtruje i zapamiętuje wybór). | Brak różnic. |
| **Edycja i dostęp do CMS** | Edycja i zapis szkicu (`id=5`), sprawdzenie menu przed i po publikacji, wylogowanie i ponowne otwarcie adresu edycji. | Zapis treści szkicu działa. Strona pojawia się w menu dopiero po publikacji. Po wylogowaniu ten sam adres edycji nie pokazuje formularza. | Zgodny z oczekiwanym. | Brak różnic. |
| **Kontakt i poczta** | Wysłanie poprawnego zgłoszenia (`POST`), odświeżenie (`F5`), zatrzymanie Mailpit, odczekanie 30 s i ponowna wysyłka, ponowne uruchomienie Mailpit. | Poprawne zgłoszenie daje `303` i jedną wiadomość w Mailpit. Odświeżenie nie ponawia wysyłki. Przy wyłączonym Mailpit po upływie limitu zwraca `503`. | Zgodny z oczekiwanym (`303` i 1 wiadomość, `F5` bez duplikatu, `503` przy wyłączonym Mailpit). | Brak różnic. |
| **Reset hasła i sesja** | Zalogowanie i zapis wyboru w `lab4.php` w profilu 1; reset hasła w profilu 2, ponowne użycie zużytego linku, logowanie nowym hasłem; odświeżenie profilu 1. | Użyty link daje `400`, nowe hasło działa. W pierwszym profilu po odświeżeniu dostęp do panelu znika, wybór w katalogu zostaje. | Zgodny z oczekiwanym. | Brak różnic. |
| **Błąd danych przy edycji** | W zalogowanym panelu otwarcie adresu `admin/admin.php?akcja=edytuj&id=0` i sprawdzenie `page_list`. | Serwer odrzuca identyfikator kodem `400`. Treści w bazie pozostają bez zmian. | Zgodny z oczekiwanym (kod `400`, brak zmian w bazie). | Brak różnic. |

---

## 7. Opis zmian z refaktoryzacji (Zadanie 2 - v1.8)

W zmienianych plikach (`contact.php`, `admin/admin.php`) zastosowano wybrane reguły PHP-FIG Coding Style: wcięcia po 4 spacje bez tabulatorów, jedna instrukcja w wierszu oraz klamra otwierająca w nowej linii przy jednowierszowej deklaracji funkcji.

### Role nowych i zmienionych funkcji (udokumentowanych przez PHPDoc)

* **`walidujDaneKontaktu($rawEmail, $rawTemat, $rawTresc): array` (`contact.php`)** - nowa funkcja wydzielona z `WyslijMailKontakt()`. Sprawdza typy, format adresu e-mail oraz długość tematu (3–120 znaków) i treści (10–2000 znaków). Zwraca tablicę `['ok' => bool, 'blad' => string, 'wartosci' => array]`. Nie wysyła poczty i nie zmienia kodu odpowiedzi HTTP.
* **`WyslijMailKontakt(array $konfiguracjaMail): array` (`contact.php`)** - zmieniona funkcja obsługująca wysyłkę formularza kontaktowego. Sprawdza token CSRF (`403`) oraz 30-sekundowy limit czasu (`429`), a następnie przekazuje surowe pola do `walidujDaneKontaktu()`. Przy błędzie walidacji ustawia `400` i zwraca komunikat wraz z wpisanymi wartościami; przy poprawnych danych wysyła wiadomość przez `wyslijMailSmtp()`, zapisuje czas wysyłki w sesji i przekierowuje kodem `303`. W razie błędu SMTP loguje wyjątek do `logs/app.log` i ustawia `503`.
* **`zweryfikujSesjeAdmina(PDO $pdoAuth): bool` (`admin/admin.php`)** - zmieniona funkcja łącząca usunięte `czyZalogowany()` z dotychczasową weryfikacją `session_version`. Sprawdza, czy użytkownik jest zalogowany oraz czy `admin_session_version` w sesji zgadza się z wartością w tabeli `admin_accounts`. Przy niezgodności lub błędnych danych czyści wyłącznie stan logowania panelu (nie usuwa wyboru produktu z `lab4.php`), odświeża token CSRF panelu i zwraca `false`. Wywoływana jest przed chronionymi widokami i zapisami w panelu.

### Uzasadnienie wyboru

* Wydzielenie `walidujDaneKontaktu()` oddziela reguły sprawdzania danych formularza od logiki HTTP, sesji i wysyłki SMTP, co ułatwia czytanie i testowanie samej walidacji bez wywoływania mailera.
* Połączenie `czyZalogowany()` i `zweryfikujSesjeAdmina()` usuwa rozproszenie sprawdzania uprawnień panelu między dwie osobne funkcje i gwarantuje jeden spójny warunek dostępu.
* Ponieważ w `lab9` funkcja `zweryfikujSesjeAdmina()` istniała już jako osobna procedura weryfikująca `session_version`.

---

## 8. Przepływ danych (Zadanie 3)

### 8.1. Cztery główne żądania

#### 1. Odczyt podstrony
* **Metoda i adres:** `GET index.php` lub `GET index.php?idp=<alias>` (np. `GET index.php?idp=filmy`).
* **Pola wejściowe:** `$_GET['idp']` (opcjonalne).
* **Funkcja/logika sprawdzająca dane:** logika w `index.php` - gdy brak `idp` lub jest pusty (`''`), ustawia alias `'glowna'`; w przeciwnym razie sprawdza typ i format wyrażeniem `/^[a-z0-9-]{1,20}$/`. Pliki PHP dołączane są ze stałych ścieżek (`__DIR__`).
* **Operacja na bazie lub poczcie:** zapytanie `$pdo->query('SELECT alias, page_title FROM page_list WHERE status = 1 ORDER BY id')` dla menu oraz `PokazPodstrone($pdo, $aktywnyIdp)` w `showpage.php` (`SELECT id, page_title, page_content FROM page_list WHERE alias = :alias AND status = 1 LIMIT 1` przez `prepare()` i `execute()`). Brak wysyłki poczty.
* **Wynik (sukces):** HTTP `200`, wyświetlenie strony z tytułem zakodowanym przez `htmlspecialchars()` oraz treścią `page_content` (oczyszczoną wcześniej przy zapisie przez HTML Purifier).
* **Wynik (błąd):** nieprawidłowy alias lub brak opublikowanego rekordu (`null`) zwraca HTTP `404` z komunikatem błędu; wyjątek serwera zapisuje wpis do `logs/app.log` i zwraca HTTP `500`.

#### 2. Zapis edycji w CMS
* **Metoda i adres:** `POST admin/admin.php`.
* **Pola wejściowe:** `$_POST['csrf_token']`, `$_POST['akcja']` (`edytuj`), `$_POST['id']`, `$_POST['page_title']`, `$_POST['page_content']`, opcjonalnie `$_POST['status']` (`'1'` lub brak).
* **Funkcje sprawdzające dane i uprawnienia:**
  * `sprawdzCsrf()` - obecność, typ `string` i zgodność `csrf_token` z `$_SESSION['csrf_admin']` przez `hash_equals()`.
  * `zweryfikujSesjeAdmina($pdoAuth)` - stan zalogowania oraz zgodność `session_version` z tabelą `admin_accounts`.
  * `parsujDodatnieId()` - sprawdzenie `id` wyrażeniem `/^[1-9][0-9]*$/` oraz `FILTER_VALIDATE_INT`.
  * `walidujDanePodstrony($_POST)` - typy `string`, długość tytułu (1–255 znaków UTF-8), wartość `status` (`null` → `0`, `'1'` → `1`), oczyszczenie treści przez `oczyscHtml()` (HTML Purifier) i długość po oczyszczeniu (1–60 000 bajtów UTF-8). Dodatkowo blokada wyłączenia podstrony o aliasie `glowna`.
* **Operacja na bazie lub poczcie:** na połączeniu `$pdoAdmin` (`prepare()` i `execute()`) najpierw `SELECT id, alias FROM page_list WHERE id = :id LIMIT 1`, a następnie `UPDATE page_list SET page_title = :page_title, page_content = :page_content, status = :status WHERE id = :id`. Brak wysyłki poczty.
* **Wynik (sukces):** przekierowanie `303 See Other` na `admin.php?msg=zapisano`, po czym `GET` (`200`) pokazuje komunikat potwierdzenia.
* **Wynik (błąd):** błędny token CSRF lub brak aktywnej sesji zwraca `403`; błędne `id` lub błąd walidacji zwraca `400` (formularz zachowuje wpisane wartości kodowane przez `htmlspecialchars()`); brak rekordu zwraca `404`; próba wyłączenia `glowna` zwraca `409`; wyjątek zapisuje wpis do `logs/app.log` i zwraca `500`.

#### 3. Wysyłka formularza kontaktowego
* **Metoda i adres:** `POST index.php?idp=kontakt`.
* **Pola wejściowe:** `$_POST['csrf_token']`, `$_POST['email']`, `$_POST['temat']`, `$_POST['tresc']`.
* **Funkcje sprawdzające dane:**
  * `sprawdzCsrfKontakt()` - zgodność `csrf_token` z `$_SESSION['csrf_kontakt']` przez `hash_equals()`.
  * Kontrola limitu czasu w `WyslijMailKontakt()` - sprawdza, czy od `$_SESSION['ostatnia_proba_kontakt']` minęło 30 sekund.
  * `walidujDaneKontaktu($rawEmail, $rawTemat, $rawTresc)` - sprawdzenie typów `string`, przycięcie białych znaków, format adresu e-mail (`FILTER_VALIDATE_EMAIL`), długość tematu (3–120 znaków UTF-8) i treści (10–2000 znaków UTF-8).
* **Operacja na bazie lub poczcie:** brak zapisu do bazy. Wysyłka wiadomości tekstowej UTF-8 przez `wyslijMailSmtp()` (`PHPMailer` + konfiguracja z `cfg_mail.php`). Nadawca (`from_address`, `from_name`) i odbiorca (`contact_to`) pochodzą wyłącznie z konfiguracji; zwalidowany e-mail klienta służy wyłącznie jako `Reply-To` (i pojawia się w treści), a temat nagłówka maila jest stały.
* **Wynik (sukces):** zapis znacznika czasu w `$_SESSION['ostatnia_proba_kontakt']`, przekierowanie `303 See Other` na `index.php?idp=kontakt&wyslano=1`, następnie `GET` (`200`) pokazuje potwierdzenie wysyłki.
* **Wynik (błąd):** błędny CSRF zwraca `403`; zbyt szybka ponowna próba zwraca `429`; błąd walidacji zwraca `400` z komunikatem i zachowanymi wartościami w polach (`htmlspecialchars()`); awaria SMTP zapisuje błąd do `logs/app.log` i zwraca `503`.

#### 4. Ustawienie nowego hasła
* **Metoda i adres:** `POST reset_hasla.php` (formularz otwierany wcześniej przez `GET reset_hasla.php?token=<64 znaki hex>`).
* **Pola wejściowe:** `$_POST['akcja']` (`ustaw_haslo`), `$_POST['csrf_token']`, `$_POST['token']`, `$_POST['haslo']`, `$_POST['haslo_powtorz']`.
* **Funkcje sprawdzające dane:**
  * Porównanie `csrf_token` z `$_SESSION['csrf_reset']` przez `hash_equals()`.
  * `czyPoprawnyFormatTokenu($rawToken)` - typ `string` oraz format `/^[0-9a-f]{64}$/`.
  * `czyTokenAktywnyWBazie($pdoAuth, $rawToken)` - sprawdzenie skrótu SHA-256 i ważności (`reset_expires_at > UTC_TIMESTAMP()`) w `admin_accounts`.
  * Walidacja haseł - typy `string`, min. 12 znaków UTF-8, maks. 72 bajty, identyczność obu pól.
* **Operacja na bazie lub poczcie:** pojedyncze zapytanie `UPDATE` na `$pdoAuth` (`prepare()` i `execute()`), które ustawia nowy `password_hash`, czyści `reset_token_hash = NULL` oraz `reset_expires_at = NULL` i zwiększa `session_version = session_version + 1` pod warunkiem `WHERE reset_token_hash = :token_hash AND reset_expires_at > UTC_TIMESTAMP()`. Następnie sprawdzane jest `$stmtUpdate->rowCount() === 1`. Brak wysyłki poczty na tym etapie.
* **Wynik (sukces):** odświeżenie `$_SESSION['csrf_reset']` i przekierowanie `303 See Other` na `admin/admin.php?msg=haslo_zmienione`.
* **Wynik (błąd):** błędny CSRF zwraca `403`; nieprawidłowy, użyty lub wygasły token (lub `rowCount() !== 1`) zwraca `400` i widok błędu tokenu; błędne hasło zwraca `400` i formularz z komunikatem; wyjątek zapisuje wpis do `logs/app.log` i zwraca `500`.

### 8.2. Podsumowanie weryfikacji bezpieczeństwa odczytów i zapytań

* Wszystkie odczyty `$_GET` i `$_POST` (`index.php`, `contact.php`, `admin/admin.php`, `reset_hasla.php`, `lab4.php`) przed użyciem sprawdzają obecność pola, typ, format i zakres wartości.
* Pliki PHP dołączane są ze stałych ścieżek (`__DIR__`, `dirname(__DIR__)`), a aliasy służą wyłącznie do wskazywania rekordów w bazie danych.
* Zapisy przez `POST` wymagające uprawnień (`dodaj`, `edytuj`, `usun` w `admin/admin.php`) weryfikują sesję oraz `session_version` i sprawdzają zgodność tokenu CSRF z sesją.
* Zapytania z danymi od użytkownika wiążą parametry przez `prepare()` i `execute()`.
* Zwykły tekst w HTML jest kodowany przez `htmlspecialchars()`, a treść HTML edytowana w CMS jest oczyszczana przez HTML Purifier (`oczyscHtml()`).
* W formularzu kontaktowym pola `From` i `To` pochodzą z `cfg_mail.php`, a zwalidowany e-mail klienta trafia wyłącznie do nagłówka `Reply-To`.
* Otwarcie linku resetującego metodą `GET` tylko sprawdza format i ważność tokenu (zapytanie `SELECT`) i go nie zużywa; token jest unieważniany dopiero pojedynczym zapytaniem `UPDATE` przy żądaniu `POST`.

---

## 9. Analiza zapytań i użycia LIMIT (Zadanie 4)

### 9.1. Trzy wybrane zapytania z kodu

| Zapytanie | Plik | Treść SQL | Ile wierszy ma zwracać / zmieniać | Co to zapewnia |
| :--- | :--- | :--- | :--- | :--- |
| **Pobranie strony po aliasie** | `showpage.php` | `SELECT id, page_title, page_content FROM page_list WHERE alias = :alias AND status = 1 LIMIT 1` | 0 lub 1 wiersz | Porównanie równością po kolumnie `alias` objętej indeksem unikalnym (`UNIQUE KEY alias`) może wskazać najwyżej jeden wiersz; warunek `status = 1` odfiltrowuje szkice, a `LIMIT 1` ogranicza wynik do jednego wiersza. |
| **Lista stron w menu** | `index.php` | `SELECT alias, page_title FROM page_list WHERE status = 1 ORDER BY id` | Wszystkie opublikowane wiersze (0 lub więcej) | Warunek `WHERE status = 1` wybiera wyłącznie opublikowane strony; brak `LIMIT` zachowuje pełną listę pozycji w menu, a `ORDER BY id` zapewnia stałą kolejność wyświetlania według klucza głównego. |
| **Zapis edycji podstrony po ID** | `admin/admin.php` | `UPDATE page_list SET page_title = :page_title, page_content = :page_content, status = :status WHERE id = :id` | 0 lub 1 wiersz | Warunek `WHERE id = :id` z porównaniem równością po kluczu głównym (`PRIMARY KEY (id)`) wskazuje najwyżej jeden konkretny rekord do aktualizacji. |

### 9.2. Plan wykonania `EXPLAIN` (odczyt opublikowanej strony po aliasie)

Wykonane zapytanie:

```sql
EXPLAIN SELECT id, page_title, page_content
FROM page_list
WHERE alias = 'filmy' AND status = 1
LIMIT 1;
```

Wynik z phpMyAdmin (baza `moja_strona_lab9`):

| id | select_type | table | type | possible_keys | key | key_len | ref | rows | Extra |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| 1 | SIMPLE | page_list | const | alias | alias | 82 | const | 1 | *(puste)* |

**Wnioski:**
* Wartość w kolumnie **`key`** to **`alias`**.
* Baza wybrała unikalny indeks `UNIQUE KEY alias` na kolumnie `alias` w tabeli `page_list`.
* Wartość `type = const` oraz `rows = 1` potwierdzają, że dzięki unikalności kolumny `alias` baza odnajduje bezpośrednio jeden wiersz po stałej wartości `'filmy'` (`ref = const`), bez skanowania całej tabeli.
* Wartość `key_len = 82` wynika z definicji kolumny `varchar(20) NOT NULL` w kodowaniu `utf8mb4` (20 × 4 bajty + 2 bajty na długość tekstu).

---

## 10. Odpowiedzialność plików (Zadanie 5)

* **Widok (publiczny, katalog, zasoby):**
  * `index.php` - punkt wejścia dla publicznych podstron, sprawdza alias `idp`, renderuje menu i treść podstrony (lub błędy `404`/`500`).
  * `lab4.php` - widok i obsługa katalogu PHP (filtrowanie i zapis wyboru w sesji).
  * `includes/naglowek.php` - wspólny nagłówek dołączany w `lab4.php`.
  * `includes/produkty.php` - dane produktów wykorzystywane przez `lab4.php`.
  * `status.php` - prosty punkt końcowy AJAX zwracający tekst `PHP działa`.
  * `css/style.css`, `css/lab3.css` - style CSS; `js/main.js`, `js/lab3.js`, `vendor/jquery-4.0.0.min.js` - skrypty JavaScript; `img/ball.png`, `img/baseball.png`, `img/tennis.png` - obrazy produktów.
* **Dostęp do bazy danych:**
  * `cfg.php` - lokalne połączenie `$pdo` (`sklep_user`, tylko `SELECT` na `page_list`; wykluczone w `.gitignore`).
  * `admin/cfg_admin.php` - lokalne połączenie `$pdoAdmin` (`sklep_admin`, `SELECT, INSERT, UPDATE, DELETE` na `page_list`; wykluczone w `.gitignore`).
  * `cfg_auth.php` - lokalne połączenie `$pdoAuth` (`sklep_auth`, `SELECT, UPDATE` na `admin_accounts`; wykluczone w `.gitignore`).
  * `showpage.php` - funkcja `PokazPodstrone()` pobierająca z `page_list` opublikowaną stronę po aliasie.
  * `sql/schema.sql`, `sql/seed.sql`, `sql/08_admin.sql` - skrypty tworzące strukturę tabel i dane startowe.
* **Panel administratora i dostęp:**
  * `admin/admin.php` - logowanie i wylogowanie, weryfikacja sesji i `session_version`, ochrona CSRF, oczyszczanie HTML przez HTML Purifier oraz operacje listy, dodawania, edycji i usuwania podstron.
  * `reset_hasla.php` - obsługa formularza prośby o link resetujący oraz jednorazowego ustawienia nowego hasła.
* **Wysyłka poczty:**
  * `cfg_mail.php` - lokalna konfiguracja SMTP (host, port, adresy nadawcy i odbiorcy oraz `base_url`; wykluczone w `.gitignore`).
  * `contact.php` - wspólna wysyłka SMTP (`wyslijMailSmtp()`), formularz kontaktowy (`PokazKontakt()`, `walidujDaneKontaktu()`, `WyslijMailKontakt()`) oraz wysyłka linku resetującego (`PrzypomnijHaslo()`).

  ---

## 12. Wyniki prób po zmianach (v1.8)

| Próba | Kroki wykonania | Oczekiwany wynik | Wynik po zmianach | Różnica i przyczyna |
| :--- | :--- | :--- | :--- | :--- |
| **Widoki i katalog** | Otwarcie strony głównej, podstrony Filmy, test AJAX (`status.php`), wejście na nieznany alias (`?idp=nieistnieje`), filtrowanie i zapis wyboru w `lab4.php`. | Strona główna, Filmy, style i AJAX do `status.php` działają. Nieznany alias daje `404`. Katalog filtruje produkty i zapamiętuje wybór. | Zgodny z oczekiwanym (`status.php` zwraca `PHP działa`, nieznany alias daje `404`, katalog filtruje i zapamiętuje wybór). | Brak różnic. |
| **Edycja i dostęp do CMS** | Edycja i zapis szkicu (`id=5`), sprawdzenie menu przed i po publikacji, wylogowanie i ponowne otwarcie adresu edycji. | Zapis treści szkicu działa. Strona pojawia się w menu dopiero po publikacji. Po wylogowaniu ten sam adres edycji nie pokazuje formularza. | Zgodny z oczekiwanym. | Brak różnic. |
| **Kontakt i poczta** | Wysłanie poprawnego zgłoszenia (`POST`), odświeżenie (`F5`), zatrzymanie Mailpit, odczekanie 30 s i ponowna wysyłka, ponowne uruchomienie Mailpit. | Poprawne zgłoszenie daje `303` i jedną wiadomość w Mailpit. Odświeżenie nie ponawia wysyłki. Przy wyłączonym Mailpit po upływie limitu zwraca `503`. | Zgodny z oczekiwanym (`303` i 1 wiadomość, `F5` bez duplikatu, `503` przy wyłączonym Mailpit). | Brak różnic. |
| **Reset hasła i sesja** | Zalogowanie i zapis wyboru w `lab4.php` w profilu 1; reset hasła w profilu 2, ponowne użycie zużytego linku, logowanie nowym hasłem; odświeżenie profilu 1. | Użyty link daje `400`, nowe hasło działa. W pierwszym profilu po odświeżeniu dostęp do panelu znika, wybór w katalogu zostaje. | Zgodny z oczekiwanym. | Brak różnic. |
| **Błąd danych przy edycji** | W zalogowanym panelu otwarcie adresu `admin/admin.php?akcja=edytuj&id=0` i sprawdzenie `page_list`. | Serwer odrzuca identyfikator kodem `400`. Treści w bazie pozostają bez zmian. | Zgodny z oczekiwanym (kod `400`, brak zmian w bazie). | Brak różnic. |
| **Start z czystej kopii** | Sklonowanie repozytorium do `test_czysta`, instalacja zależności przez `php.exe composer.phar install`, utworzenie bazy `czysta`, import `sql/schema.sql`, `sql/seed.sql` i `sql/08_admin.sql`, nadanie uprawnień, dodanie konta admina, skopiowanie 4 konfiguracji z `*.example.php` oraz sprawdzenie sklepu, panelu i wysyłki w Mailpit. | W nowej kopii z Git działają instalacja pakietów oraz odtworzone baza, konto, konfiguracje i poczta; sklep, panel i wysyłka działają z tej kopii. | Zgodny z oczekiwanym — sklep, panel CMS i wysyłka z formularza kontaktowego działają z czystej kopii. | Użyto `C:\xampp\php\php.exe` z `composer.phar` (brak `composer` w `PATH`). Przy pierwszym wejściu do panelu wystąpił błąd `500` (`SQLSTATE[HY000] [1045]` dla `sklep_auth@localhost`); po uzgodnieniu konfiguracji i uprawnień dla używanego konta `sklep_auth` wszystko zadziałało. |