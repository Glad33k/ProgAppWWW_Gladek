# Sklep z piłkami (`sklep-pilkarski-v1.8`) — Laboratorium 9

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

W katalogu głównym projektu (`lab8/`) zainstaluj biblioteki zdefiniowane w `composer.json` i `composer.lock` (`phpmailer/phpmailer` oraz `ezyang/htmlpurifier`):

```bash
composer install
```

*(Lokalny skrypt `vendor/jquery-4.0.0.min.js` pozostaje w repozytorium niezależnie od katalogu pakietów Composera).*

---

## 3. Odtworzenie bazy danych i plików konfiguracyjnych

1. W **phpMyAdmin** utwórz bazę danych **`moja_strona_lab8`** z kodowaniem `utf8mb4_unicode_ci`.
2. Zaimportuj kolejno dwa skrypty SQL z katalogu `sql/`:
   - `sql/seed.sql` — tworzy tabelę `page_list` oraz wypełnia ją podstronami startowymi (w tym opublikowaną stroną `kontakt` ze statusem `1` oraz przykładowym szkicem ze statusem `0`).
   - `sql/08_admin.sql` — tworzy tabelę `admin_accounts` w kodowaniu `utf8mb4` (pola resetu `reset_token_hash` i `reset_expires_at` dopuszczają `NULL`).
3. Utwórz w MySQL trzech dedykowanych użytkowników zgodnie z zasadą najmniejszych uprawnień:
   - `sklep_user` — wyłącznie `SELECT` na `moja_strona_lab8.page_list`
   - `sklep_admin` — `SELECT, INSERT, UPDATE, DELETE` na `moja_strona_lab8.page_list`
   - `sklep_auth` — wyłącznie `SELECT, UPDATE` na `moja_strona_lab8.admin_accounts`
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
* **`$pdo` (`cfg.php`, użytkownik `sklep_user`)** — odczytuje opublikowane podstrony (`SELECT` na `page_list` gdzie `status = 1`) w publicznej części serwisu (`index.php`, `showpage.php`). * **`$pdoAdmin` (`admin/cfg_admin.php`, użytkownik `sklep_admin`)** — zarządza treścią podstron (`SELECT, INSERT, UPDATE, DELETE` na `page_list`) w panelu CMS (`admin/admin.php`).
* **`$pdoAuth` (`cfg_auth.php`, użytkownik `sklep_auth`)** — obsługuje wyłącznie konto administratora, weryfikację `session_version` oraz proces resetu hasła (`SELECT, UPDATE` na `admin_accounts` w `admin/admin.php`, `contact.php` oraz `reset_hasla.php`).  ### Wspólna wysyłka SMTP i jednorazowy reset hasła * **`wyslijMailSmtp()` (`contact.php`)** — wspólna funkcja wysyłająca wiadomości tekstowe UTF-8 przez PHPMailer i lokalny serwer SMTP z konfiguracji `cfg_mail.php`, wykorzystywana przez formularz kontaktowy (`WyslijMailKontakt()`), przypomnienie hasła (`PrzypomnijHaslo()`) oraz gotowa do użycia w kolejnych powiadomieniach sklepu. * **Jednorazowe użycie linku (`reset_hasla.php`)** — wejście metodą `GET` jedynie sprawdza ważność skrótu SHA-256 bez jego zużycia. Dopiero wysłanie formularza `POST` wykonuje pojedyncze zapytanie `UPDATE` na `$pdoAuth`, które jednocześnie zapisuje nowy `password_hash`, zeruje `reset_token_hash = NULL` i `reset_expires_at = NULL` oraz zwiększa `session_version` o `1` pod warunkiem `WHERE reset_token_hash = :token_hash AND reset_expires_at > UTC_TIMESTAMP()`. Sprawdzenie `$stmtUpdate->rowCount() === 1` gwarantuje, że wyłącznie pierwsze żądanie zakończy się sukcesem (`303`), a każda kolejna próba zwróci `400`.

---

## 6. Scenariusze i wyniki prób weryfikacyjnych



---

## 7. Wyniki prób przed zmianami (stan wyjściowy — lab9)

| Próba | Kroki wykonania | Oczekiwany wynik | Wynik przed zmianami | Różnica i przyczyna |
| :--- | :--- | :--- | :--- | :--- |
| **Widoki i katalog** | Otwarcie strony głównej, podstrony Filmy, test AJAX (`status.php`), wejście na nieznany alias (`?idp=nieistnieje`), filtrowanie i zapis wyboru w `lab4.php`. | Strona główna, Filmy, style i AJAX do `status.php` działają. Nieznany alias daje `404`. Katalog filtruje produkty i zapamiętuje wybór. | Zgodny z oczekiwanym (`status.php` zwraca `PHP działa`, nieznany alias daje `404`, katalog filtruje i zapamiętuje wybór). | Brak różnic. |
| **Edycja i dostęp do CMS** | Edycja i zapis szkicu (`id=5`), sprawdzenie menu przed i po publikacji, wylogowanie i ponowne otwarcie adresu edycji. | Zapis treści szkicu działa. Strona pojawia się w menu dopiero po publikacji. Po wylogowaniu ten sam adres edycji nie pokazuje formularza. | Zgodny z oczekiwanym. | Brak różnic. |
| **Kontakt i poczta** | Wysłanie poprawnego zgłoszenia (`POST`), odświeżenie (`F5`), zatrzymanie Mailpit, odczekanie 30 s i ponowna wysyłka, ponowne uruchomienie Mailpit. | Poprawne zgłoszenie daje `303` i jedną wiadomość w Mailpit. Odświeżenie nie ponawia wysyłki. Przy wyłączonym Mailpit po upływie limitu zwraca `503`. | Zgodny z oczekiwanym (`303` i 1 wiadomość, `F5` bez duplikatu, `503` przy wyłączonym Mailpit). | Brak różnic. |
| **Reset hasła i sesja** | Zalogowanie i zapis wyboru w `lab4.php` w profilu 1; reset hasła w profilu 2, ponowne użycie zużytego linku, logowanie nowym hasłem; odświeżenie profilu 1. | Użyty link daje `400`, nowe hasło działa. W pierwszym profilu po odświeżeniu dostęp do panelu znika, wybór w katalogu zostaje. | Zgodny z oczekiwanym. | Brak różnic. |
| **Błąd danych przy edycji** | W zalogowanym panelu otwarcie adresu `admin/admin.php?akcja=edytuj&id=0` i sprawdzenie `page_list`. | Serwer odrzuca identyfikator kodem `400`. Treści w bazie pozostają bez zmian. | Zgodny z oczekiwanym (kod `400`, brak zmian w bazie). | Brak różnic. |

---

## 8. Opis zmian z refaktoryzacji (Zadanie 2 — v1.8)

W zmienianych plikach (`contact.php`, `admin/admin.php`) zastosowano wybrane reguły PHP-FIG Coding Style: wcięcia po 4 spacje bez tabulatorów, jedna instrukcja w wierszu oraz klamra otwierająca w nowej linii przy jednowierszowej deklaracji funkcji.

### Role nowych i zmienionych funkcji (udokumentowanych przez PHPDoc)

* **`walidujDaneKontaktu($rawEmail, $rawTemat, $rawTresc): array` (`contact.php`)** — nowa funkcja wydzielona z `WyslijMailKontakt()`. Sprawdza typy, format adresu e-mail oraz długość tematu (3–120 znaków) i treści (10–2000 znaków). Zwraca tablicę `['ok' => bool, 'blad' => string, 'wartosci' => array]`. Nie wysyła poczty i nie zmienia kodu odpowiedzi HTTP.
* **`WyslijMailKontakt(array $konfiguracjaMail): array` (`contact.php`)** — zmieniona funkcja obsługująca wysyłkę formularza kontaktowego. Sprawdza token CSRF (`403`) oraz 30-sekundowy limit czasu (`429`), a następnie przekazuje surowe pola do `walidujDaneKontaktu()`. Przy błędzie walidacji ustawia `400` i zwraca komunikat wraz z wpisanymi wartościami; przy poprawnych danych wysyła wiadomość przez `wyslijMailSmtp()`, zapisuje czas wysyłki w sesji i przekierowuje kodem `303`. W razie błędu SMTP loguje wyjątek do `logs/app.log` i ustawia `503`.
* **`zweryfikujSesjeAdmina(PDO $pdoAuth): bool` (`admin/admin.php`)** — zmieniona funkcja łącząca usunięte `czyZalogowany()` z dotychczasową weryfikacją `session_version`. Sprawdza, czy użytkownik jest zalogowany oraz czy `admin_session_version` w sesji zgadza się z wartością w tabeli `admin_accounts`. Przy niezgodności lub błędnych danych czyści wyłącznie stan logowania panelu (nie usuwa wyboru produktu z `lab4.php`), odświeża token CSRF panelu i zwraca `false`. Wywoływana jest przed chronionymi widokami i zapisami w panelu.

### Uzasadnienie wyboru

* Wydzielenie `walidujDaneKontaktu()` oddziela reguły sprawdzania danych formularza od logiki HTTP, sesji i wysyłki SMTP, co ułatwia czytanie i testowanie samej walidacji bez wywoływania mailera.
* Połączenie `czyZalogowany()` i `zweryfikujSesjeAdmina()` usuwa rozproszenie sprawdzania uprawnień panelu między dwie osobne funkcje i gwarantuje jeden spójny warunek dostępu.
* Ponieważ w `lab8` funkcja `zweryfikujSesjeAdmina()` istniała już jako osobna procedura weryfikująca `session_version`, dodatkowym miejscem z powtórzonym kodem w projekcie są funkcje zapisujące błędy do `logs/app.log`: `zapiszLogBledu()` (`admin/admin.php`), `zapiszLogKontaktu()` (`contact.php`) oraz `zapiszLogResetu()` (`contact.php`) — różnią się jedynie prefiksem w treści wpisu (`[ADMIN]`, `[KONTAKT]`, `[RESET]`). W tym etapie pozostawiono je bez zmian, poza zakresem Zadania 2.