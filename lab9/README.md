# Sklep z piłkami (`sklep-pilkarski-v1.7`) — Laboratorium 8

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

| Próba | Kroki wykonania | Oczekiwany wynik | Rzeczywisty wynik |
| :--- | :--- | :--- | :--- |
| **Kontakt i odświeżenie** | 1. Otwórz `index.php?idp=kontakt` z włączoną zakładką **Sieć (Network)**.<br>2. Wypełnij poprawny adres e-mail, temat oraz treść zawierającą polskie znaki (`ą, ć, ę, ł, ń, ó, ś, ź, ż`) i wyślij formularz (`POST`).<br>3. Sprawdź odebraną wiadomość w Mailpit, a następnie odśwież stronę klawiszem `F5`. | 1. `POST` zwraca `303 See Other`, po czym następuje żądanie `GET` (`200 OK`) z komunikatem potwierdzenia.<br>2. W Mailpit widnieje 1 wiadomość UTF-8 z `From` i `To` z konfiguracji, `Reply-To` klienta oraz stałym tematem w nagłówku.<br>3. Odświeżenie (`F5`) wykonuje wyłącznie `GET` i nie wysyła drugiej wiadomości. | **Zgodny z oczekiwanym.** W panelu Sieć zarejestrowano sekwencję `POST 303` -> `GET 200`, Mailpit odebrał 1 wiadomość UTF-8 z poprawnymi nagłówkami i polskimi znakami, a odświeżenie nie ponowiło wysyłki. |
| **Błędy i awaria poczty** | 1. Wyślij formularz kontaktowy ponownie przed upływem 30 sekund.<br>2. Po odczekaniu 30 s wyślij błędny e-mail lub puste/za krótkie pole.<br>3. Usuń lub zmień wartość `csrf_token` w DevTools i wyślij formularz.<br>4. Zatrzymaj Mailpit i po upływie 30 s wyślij poprawne dane kontaktowe. | 1. Zbyt szybka kolejna wysyłka zwraca `429`.<br>2. Błędny e-mail lub puste pole zwraca `400` i zachowuje zakodowane wartości w polach.<br>3. Brak lub błąd tokenu CSRF zwraca `403`.<br>4. Przy wyłączonym Mailpit, po upływie limitu, kontakt zwraca `503` i ogólny komunikat. | **Zgodny z oczekiwanym.** Poszczególne próby zwróciły odpowiednio kody `429`, `400`, `403` oraz `503` po zatrzymaniu usługi Mailpit (szczegół błędu trafił wyłącznie do `logs/app.log`). |
| **Prośba o link** | 1. Otwórz `reset_hasla.php` i wyślij adres e-mail nienależący do konta.<br>2. Odczekaj 30 s i wyślij adres e-mail zapisany przy koncie administratora w `admin_accounts`.<br>3. Sprawdź kody w panelu Sieć, skrzynkę Mailpit oraz zawartość tabeli `admin_accounts`. | 1. Znany i nieznany adres zwracają `POST 303` -> `GET 200` oraz ten sam komunikat: *„Jeśli adres należy do konta, sprawdź skrzynkę”*.<br>2. Mailpit odbiera link `reset_hasla.php?token=...` tylko dla istniejącego konta; wiadomość nie zawiera hasła.<br>3. W bazie zapisany jest 64-znakowy skrót SHA-256 kodu oraz termin ważności w UTC (+15 min). | **Zgodny z oczekiwanym.** Dla obu adresów zwrócono `303` -> `200` i identyczny komunikat, Mailpit odebrał wiadomość z linkiem (bez hasła) wyłącznie dla konta z bazy, a w `admin_accounts` zapisano skrót SHA-256 i `reset_expires_at` w UTC. |
| **Zmiana hasła i sesja** | 1. Zaloguj się do `admin/admin.php` w oknie A i wybierz produkt w `lab4.php`.<br>2. Otwórz link z Mailpit w oknie B metodą `GET` dwa razy pod rząd.<br>3. Wpisz i zapisz nowe hasło (min. 12 znaków, maks. 72 bajty).<br>4. Przetestuj logowanie starym i nowym hasłem oraz odśwież okno A. | 1. Dwa wejścia przez `GET` nie zużywają linku i pokazują formularz nowego hasła.<br>2. Zapis przekierowuje `303` do logowania, czyści pola resetu do `NULL` i zwiększa `session_version` o `1`.<br>3. Stare hasło jest odrzucane (`401`), nowe pozwala się zalogować.<br>4. Sesja sprzed resetu (okno A) traci dostęp do CMS, ale zachowuje wybór produktu w `lab4.php`. | **Zgodny z oczekiwanym.** Dwa żądania `GET` nie zużyły tokenu; po zapisie nowego hasła nastąpiło przekierowanie `303`, stare hasło zwróciło `401`, nowe zalogowało do panelu, a okno A utraciło dostęp do CMS przy zachowaniu wyboru produktu. |
| **Ważność linku** | 1. Otwórz ponownie użyty wcześniej link resetu.<br>2. Wygeneruj nowy link resetu i otwórz poprzedni.<br>3. Dla aktywnego tokenu ustaw w bazie `reset_expires_at` na czas przeszły i spróbuj otworzyć link oraz zapisać nowe hasło. | 1. Użyty link zwraca `400`.<br>2. Zastąpiony przez nową prośbę link zwraca `400`.<br>3. Wygasły link zwraca `400` i nie zmienia hasła w bazie. | **Zgodny z oczekiwanym.** Próby użycia linku zużytego, zastąpionego nowym oraz wygasłego w UTC zwróciły kod `400` i nie zmodyfikowały `password_hash`. |
| **Funkcje z poprzednich zajęć** | 1. Zaloguj się do `admin/admin.php`, edytuj podstronę i zapisz ją jako szkic (`status = 0`), a następnie przywróć pierwotny stan.<br>2. Sprawdź działanie katalogu PHP (`lab4.php`), podstrony z filmami oraz skryptów JS/AJAX. | 1. Panel poprawnie zapisuje zmiany w `page_list`.<br>2. Szkic (`status = 0`) jest ukryty w menu i zwraca `404` przy bezpośrednim wywołaniu.<br>3. Katalog produktów, osadzone filmy oraz JS/AJAX działają poprawnie; dane testowe są przywrócone. | **Zgodny z oczekiwanym.** Zapis podstron w CMS działa poprawnie, szkic ze statusem `0` pozostaje ukryty (`404`), katalog, filmy i funkcje JS/AJAX działają bez błędów, a dane startowe przywrócono. |

---

## 7. Wyniki prób przed zmianami (stan wyjściowy — lab9)

| Próba | Kroki wykonania | Oczekiwany wynik | Wynik przed zmianami | Różnica i przyczyna |
| :--- | :--- | :--- | :--- | :--- |
| **Widoki i katalog** | Otwarcie strony głównej, podstrony Filmy, test AJAX (`status.php`), wejście na nieznany alias (`?idp=nieistnieje`), filtrowanie i zapis wyboru w `lab4.php`. | Strona główna, Filmy, style i AJAX do `status.php` działają. Nieznany alias daje `404`. Katalog filtruje produkty i zapamiętuje wybór. | Zgodny z oczekiwanym (`status.php` zwraca `PHP działa`, nieznany alias daje `404`, katalog filtruje i zapamiętuje wybór). | Brak różnic. |
| **Edycja i dostęp do CMS** | Edycja i zapis szkicu (`id=5`), sprawdzenie menu przed i po publikacji, wylogowanie i ponowne otwarcie adresu edycji. | Zapis treści szkicu działa. Strona pojawia się w menu dopiero po publikacji. Po wylogowaniu ten sam adres edycji nie pokazuje formularza. | Zgodny z oczekiwanym. | Brak różnic. |
| **Kontakt i poczta** | Wysłanie poprawnego zgłoszenia (`POST`), odświeżenie (`F5`), zatrzymanie Mailpit, odczekanie 30 s i ponowna wysyłka, ponowne uruchomienie Mailpit. | Poprawne zgłoszenie daje `303` i jedną wiadomość w Mailpit. Odświeżenie nie ponawia wysyłki. Przy wyłączonym Mailpit po upływie limitu zwraca `503`. | Zgodny z oczekiwanym (`303` i 1 wiadomość, `F5` bez duplikatu, `503` przy wyłączonym Mailpit). | Brak różnic. |
| **Reset hasła i sesja** | Zalogowanie i zapis wyboru w `lab4.php` w profilu 1; reset hasła w profilu 2, ponowne użycie zużytego linku, logowanie nowym hasłem; odświeżenie profilu 1. | Użyty link daje `400`, nowe hasło działa. W pierwszym profilu po odświeżeniu dostęp do panelu znika, wybór w katalogu zostaje. | Zgodny z oczekiwanym. | Brak różnic. |
| **Błąd danych przy edycji** | W zalogowanym panelu otwarcie adresu `admin/admin.php?akcja=edytuj&id=0` i sprawdzenie `page_list`. | Serwer odrzuca identyfikator kodem `400`. Treści w bazie pozostają bez zmian. | Zgodny z oczekiwanym (kod `400`, brak zmian w bazie). | Brak różnic. |