# Sklep z piłkami — Laboratorium 7 (`sklep-pilkarski-v1.6`)

## Instrukcja odtworzenia środowiska

### 1. Uruchomienie serwera lokalnego
1. Skopiuj katalog `lab7` do folderu `htdocs` instalacji **XAMPP** (`C:\xampp\htdocs\lab7`).
2. Uruchom w panelu sterowania XAMPP usługi **Apache** oraz **MySQL** (MariaDB).

### 2. Instalacja zależności przez Composer
W katalogu głównym projektu (`lab7/`) zainstaluj bibliotekę **HTML Purifier** na podstawie `composer.json` i `composer.lock`:

```bash
composer install
```

*(Katalog PHP `vendor/` jest ignorowany przez Git poza plikiem `vendor/jquery-4.0.0.min.js`).*

### 3. Odtworzenie bazy danych i tabeli
1. Otwórz w przeglądarce `http://localhost/phpmyadmin`.
2. Przejdź do zakładki **Import** (lub **SQL**) i wykonaj kolejno:
   - `sql/schema.sql` — tworzy bazę `moja_strona` oraz tabelę `page_list` z kodowaniem `utf8mb4_unicode_ci` (wszystkie kolumny `NOT NULL`, klucz główny `id`, unikalny indeks na `alias`),
   - `sql/seed.sql` — importuje podstrony z laboratorium 5 (`glowna`, `produkt`, `kontakt`, `filmy` ze `status = 1`) oraz jeden szkic (`szkic` ze `status = 0`).

### 4. Utworzenie lokalnych użytkowników bazy danych
W zakładce **SQL** w phpMyAdmin (jako administrator `root`) utwórz osobnych użytkowników dla części publicznej (tylko odczyt `SELECT`) oraz panelu administracyjnego (`SELECT, INSERT, UPDATE, DELETE`):

```sql
CREATE USER 'sklep_user'@'localhost' IDENTIFIED BY 'HASLO_PUBLICZNE';
GRANT SELECT ON moja_strona.page_list TO 'sklep_user'@'localhost';

CREATE USER 'sklep_admin'@'localhost' IDENTIFIED BY 'HASLO_ADMINA';
GRANT SELECT, INSERT, UPDATE, DELETE ON moja_strona.page_list TO 'sklep_admin'@'localhost';

FLUSH PRIVILEGES;
```

### 5. Konfiguracja połączeń PDO, konta administratora i uruchomienie aplikacji
1. Skopiuj `cfg.example.php` jako `cfg.php` w katalogu `lab7/` i uzupełnij dane użytkownika `sklep_user`.
2. Skopiuj `admin/cfg_admin.example.php` jako `admin/cfg_admin.php`, uzupełnij dane użytkownika `sklep_admin` oraz wygeneruj hash hasła lokalnego administratora (np. poleceniem `php -r "echo password_hash('TwojeHasloAdmina', PASSWORD_DEFAULT);"`), wpisując wynik do `$adminPassHash`.
3. Otwórz projekt w przeglądarce:
   - Strona główna: `http://localhost/lab7/index.php`
   - Katalog PHP: `http://localhost/lab7/lab4.php`
   - Panel CMS: `http://localhost/lab7/admin/admin.php`

---

## Mechanizmy bezpieczeństwa i przepływ żądania w `admin/admin.php`

- **Sesja (`$_SESSION['admin_zalogowany']`)**: kontroluje uwierzytelnienie administratora; ciasteczko sesji działa z flagami `httponly` oraz `samesite=Lax`. Po poprawnym logowaniu wywoływane jest `session_regenerate_id(true)`.
- **Ochrona CSRF (`$_SESSION['csrf_admin']`)**: token tworzony przez `bin2hex(random_bytes(32))` jest wymagany w każdym żądaniu `POST` (logowanie, wylogowanie, dodawanie, edycja, usuwanie) i weryfikowany funkcją `hash_equals()`. Po logowaniu i wylogowaniu token jest generowany na nowo.
- **Parametryzowane zapytania PDO (`prepare` + `execute`)**: chronią przed wstrzyknięciem SQL (`SQL injection`). Operacje `UPDATE` i `DELETE` zawsze filtrują rekord po `WHERE id = :id`.
- **Oczyszczanie HTML (`HTML Purifier`)**: filtruje treść `page_content` przed zapisem do bazy na podstawie białej listy dozwolonych tagów, klas, identyfikatorów oraz osadzeń `iframe` wyłącznie z `https://www.youtube.com/embed/...`, usuwając znaczniki `<script>`, atrybuty zdarzeń (`onclick`, `onerror` itp.) oraz adresy `javascript:`.

---

## Dokumentacja prób i wyników testów

Weryfikację przeprowadzono w przeglądarce przy otwartych narzędziach deweloperskich (zakładki **Network / Sieć**, **Application / Pamięć** oraz **Console / Konsola**) oraz w **phpMyAdmin** w tabeli `moja_strona.page_list`.

| Próba | Kroki wykonania | Oczekiwany wynik | Rzeczywisty wynik |
| :--- | :--- | :--- | :--- |
| **1. Dostęp do panelu** | 1. Otwarto `http://localhost/lab7/admin/admin.php` w oknie prywatnym bez logowania.<br>2. Wywołano adresy `admin.php?akcja=dodaj`, `admin.php?akcja=edytuj&id=1` oraz `admin.php?akcja=usun&id=2`.<br>3. Wysłano bezpośrednie żądania `POST` (z aktualnym tokenem CSRF z formularza logowania) dla akcji `dodaj`, `edytuj` oraz `usun` bez zalogowanej sesji. | Bez logowania wyświetlany jest wyłącznie formularz logowania (brak listy podstron i formularzy CRUD). Bezpośrednie żądania `POST` zwracają status `HTTP 403`, a zawartość tabeli `page_list` w bazie nie ulega zmianie. | **Zgodny.** Wszystkie żądania `GET` pokazały formularz logowania (`GET 200`). Bezpośrednie próby `POST` zwróciły `POST 403` z komunikatem o braku uprawnień, a rekordy w bazie pozostały nienaruszone. |
| **2. Logowanie i sesja** | 1. Zapisano wybór produktu w `lab4.php` i odczytano wartość ciasteczka `PHPSESSID`.<br>2. W `admin/admin.php` wpisano błędne hasło.<br>3. Zalogowano się poprawnym loginem i hasłem, sprawdzając `PHPSESSID` w narzędziach deweloperskich.<br>4. Kliknięto „Wyloguj”, sprawdzono próbę zapisu oraz powrócono do `lab4.php`. | Błędne hasło zwraca `HTTP 401`, ponownie pokazuje formularz i nie ustawia flagi logowania. Poprawne logowanie zmienia identyfikator sesji (`PHPSESSID`) i otwiera listę podstron (`POST 303` -> `GET 200`). Po wylogowaniu próba zapisu daje `403`, a wcześniejszy wybór w `lab4.php` pozostaje w sesji. | **Zgodny.** Błędne logowanie zwróciło `POST 401`. Poprawne logowanie wykonało `POST 303` -> `GET 200` i podmieniło wartość `PHPSESSID`. Po wylogowaniu (`POST 303` -> `GET 200`) zapis był zablokowany (`403`), a zapisany wybór w `lab4.php` nadal był widoczny. |
| **3. Dodanie i publikacja** | 1. Kliknięto „Nowa podstrona”, wpisano `alias = 'test-strona'`, tytuł oraz treść bez zaznaczania „Opublikowana” i zapisano.<br>2. Sprawdzono menu w `index.php` oraz adres `index.php?idp=test-strona`.<br>3. W panelu edytowano `test-strona`, zaznaczono „Opublikowana” i zapisano.<br>4. Spróbowano dodać kolejną podstronę z tym samym aliasem `test-strona`. | Szkic (`status = 0`) nie pojawia się w menu sklepu i zwraca `HTTP 404` pod `?idp=test-strona`. Po publikacji (`status = 1`) link pojawia się w menu, a podstrona zwraca `HTTP 200`. Próba dodania powtórzonego aliasu zwraca `HTTP 409` bez utworzenia duplikatu w bazie. | **Zgodny.** Dla szkicu brak linku w menu i `GET 404`; po publikacji link pojawił się w nawigacji i otworzył treść (`GET 200`). Próba dodania duplikatu `test-strona` zwróciła `POST 409` i komunikat o zajętym aliasie; w bazie pozostał tylko jeden rekord. |
| **4. Edycja i odświeżenie** | 1. Otwarto edycję podstrony testowej `test-strona`, zmieniono jej tytuł i treść HTML, po czym kliknięto „Zapisz zmiany”.<br>2. Sprawdzono w panelu Network kody odpowiedzi oraz odświeżono stronę (`F5`).<br>3. Ponownie otwarto edycję tej samej podstrony i kliknięto „Zapisz zmiany” bez modyfikacji żadnego pola. | Zapis wykonuje `POST 303`, a następnie `GET 200` z komunikatem sukcesu; `id` i `alias` w bazie nie ulegają zmianie. Odświeżenie (`F5`) wykonuje wyłącznie `GET 200` bez ponownego wysyłania formularza. Zapis niezmienionych pól również kończy się sukcesem (`POST 303` -> `GET 200`). | **Zgodny.** W Network zarejestrowano sekwencję `POST 303` -> `GET 200`, `id` i `alias` pozostały bez zmian, a `F5` odświeżyło widok metodą `GET`. Zapis bez modyfikacji pól również zakończył się przekierowaniem `POST 303` -> `GET 200`. |
| **5. Usuwanie i strona główna** | 1. Otwarto `admin.php?akcja=usun&id=6` (`test-strona`) metodą `GET`, a następnie kliknięto „Anuluj”.<br>2. Ponownie otwarto potwierdzenie usunięcia `test-strona` i zatwierdzono formularz przyciskiem „Usuń podstronę”.<br>3. Spróbowano usunąć stronę główną `glowna` (`id = 1`) oraz wyłączyć jej publikację w edycji. | `GET` oraz „Anuluj” nie usuwają rekordu. Potwierdzony `POST` wykonuje `DELETE ... WHERE id = :id` (`POST 303` -> `GET 200`) i usuwa wyłącznie wskazany rekord. Próba usunięcia lub wyłączenia `glowna` zwraca `HTTP 409`, a pozostałe podstrony działają poprawnie. | **Zgodny.** `GET` i „Anuluj” pozostawiły rekord w bazie. Potwierdzenie usunęło wyłącznie `test-strona` (`POST 303` -> `GET 200`). Zarówno próba usunięcia, jak i odznaczenia publikacji dla `glowna` zwróciła `POST 409` bez zmian w bazie. |
| **6. Walidacja i token CSRF** | 1. Wysłano formularz z pustym tytułem (`"   "`), następnie wywołano `id=0`, `id[]=1` oraz niepoprawny alias `Test_123!`.<br>2. Wywołano edycję i usuwanie dla nieistniejącego dodatniego `id=99999`.<br>3. Zmodyfikowano wartość ukrytego pola `csrf_token` przed wysłaniem formularza zapisu. | Błędne dane wejściowe zwracają `HTTP 400`, nieistniejące dodatnie `id` zwraca `HTTP 404`, a brak lub zmiana tokenu CSRF zwraca `HTTP 403`. W żadnym przypadku dane w bazie nie ulegają zmianie. | **Zgodny.** Pusty tytuł, `id=0`, `id[]=1` oraz błędny alias zwróciły `400`; `id=99999` zwróciło `404`; zmodyfikowany `csrf_token` zwrócił `403`. Tabela `page_list` pozostała niezmieniona. |
| **7. Treść HTML i stare funkcje** | 1. W treści podstrony testowej zapisano: `<p>Zażółć gęślą jaźń</p><script>alert(1)</script><p onclick="alert(2)">Tekst</p></textarea><script>alert(3)</script>`.<br>2. Sprawdzono podgląd w edytorze CMS oraz widok publiczny w sklepie (w tym konsolę JS).<br>3. Sprawdzono działanie strony głównej, 3 filmów YouTube (`?idp=filmy`), przycisku AJAX (`status.php`) oraz katalogu `lab4.php`.<br>4. Usunięto rekord testowy. | Skrypty, atrybut `onclick` oraz próba zamknięcia `</textarea>` zostają zneutralizowane przez HTML Purifier i `htmlspecialchars()` — żaden kod JS nie uruchamia się w panelu ani sklepie. Zachowane są polskie znaki, filmy YouTube, AJAX oraz katalog z sesją. | **Zgodny.** Po zapisie HTML Purifier usunął znaczniki `<script>` i atrybut `onclick`, a `</textarea>` zostało poprawnie zakodowane w formularzu; brak alertów i błędów w konsoli. Polskie znaki, 3 filmy, AJAX oraz `lab4.php` działają poprawnie. |
| **8. Awaria połączenia panelu** | 1. W `admin/cfg_admin.php` zmieniono tymczasowo port bazy danych na błędny (`$dbAdminPort = 3307;`).<br>2. Odświeżono `admin/admin.php`, sprawdzono kod odpowiedzi HTTP, treść komunikatu na ekranie oraz wpis w `logs/app.log`.<br>3. Otwarto publiczną stronę `index.php` (korzystającą z `cfg.php`).<br>4. Przywrócono port `3306` w `admin/cfg_admin.php`. | Panel CMS zwraca `HTTP 500` z ogólnym komunikatem bez haseł, zapytań SQL ani ścieżek; szczegóły wyjątku zapisują się wyłącznie w `logs/app.log`. Publiczny odczyt sklepu przez `cfg.php` działa normalnie (`HTTP 200`). | **Zgodny.** `admin/admin.php` zwrócił `GET 500` z ogólnym komunikatem błędu, a szczegół `PDOException` zapisał się w `logs/app.log`. Sklep pod `index.php` działał nieprzerwanie (`GET 200`). Po przywróceniu portu `3306` panel wrócił do normy. |