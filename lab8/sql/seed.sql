-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Lis 26, 2026 at 01:05 AM
-- Wersja serwera: 10.11.19-MariaDB
-- Wersja PHP: 8.5.13

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Baza danych: `moja_strona`
--

--
-- Zrzut danych tabeli `page_list`
--

INSERT INTO `page_list` (`id`, `alias`, `page_title`, `page_content`, `status`) VALUES
(1, 'glowna', 'Strona główna', '<div class=\"wyszukiwarka-kontener\">\r\n    <label for=\"wyszukiwarka-produktow\">Szukaj produktu:</label>\r\n    <input type=\"search\" id=\"wyszukiwarka-produktow\" placeholder=\"Wpisz nazwę...\">\r\n    <div aria-live=\"polite\" id=\"obszar-statusu\">\r\n        <p id=\"licznik-wynikow\">Znaleziono produktów: 3</p>\r\n        <p id=\"brak-wynikow\" hidden>Brak produktów spełniających kryteria wyszukiwania.</p>\r\n    </div>\r\n</div>\r\n        <h2>Katalog produktów</h2>\r\n        <div class=\"katalog-grid\">\r\n            <article class=\"karta-produktu\">\r\n                <a href=\"index.php?idp=produkt\">\r\n                    <img src=\"img/ball.png\" alt=\"Piłka do piłki nożnej\" width=\"256\" height=\"256\">\r\n                    <h3>Piłka do piłki nożnej</h3>\r\n                    <p>Piłka czarno-biała do piłki nożnej</p>\r\n                    <p class=\"cena\">19.99zł</p>\r\n                </a>\r\n            </article>\r\n\r\n            <article class=\"karta-produktu\">\r\n            <img src=\"img/tennis.png\" alt=\"Piłka tenisowa\" width=\"256\" height=\"256\">\r\n            <h3>Piłka do tenisa</h3>\r\n            <p>Żółta piłka do tenisa ziemnego</p>\r\n            <p class=\"cena\">9.99zł</p>\r\n            </article>\r\n\r\n            <article class=\"karta-produktu\">\r\n                <img src=\"img/baseball.png\" alt=\"Piłka do kosza\" width=\"256\" height=\"256\">\r\n                <h3>Piłka do baseballa</h3>\r\n                <p>Biała piłka do baseballa</p>\r\n                <p class=\"cena\">24.99zł</p>\r\n            </article>\r\n        </div>\r\n        <section id=\"demo-jquery\">\r\n        <h2>Demonstracja Animacji jQuery</h2>\r\n        \r\n        <div class=\"kontener-animacji\">\r\n            <button type=\"button\" id=\"anim-a\" class=\"przycisk-anim\" aria-pressed=\"false\">Animacja A</button>\r\n            <button type=\"button\" id=\"anim-b\" class=\"przycisk-anim\">Animacja B</button>\r\n            <button type=\"button\" id=\"anim-c\" class=\"przycisk-anim\">Animacja C</button>\r\n        </div>\r\n\r\n        <div style=\"margin-top: 15px;\">\r\n            <span role=\"status\" id=\"status-anim-c\">Kroków: 0</span>\r\n        </div>\r\n\r\n        <div style=\"margin-top: 20px;\">\r\n            <button type=\"button\" id=\"btn-reset\">Resetuj A i C</button>\r\n        </div>\r\n\r\n        <div class=\"ajax\">\r\n            <h3>Test komunikacji z serwerem</h3>\r\n            <button type=\"button\" id=\"btn-ajax\">Sprawdź serwer</button>\r\n            <div role=\"status\" id=\"status-ajax\" style=\"margin-top: 10px; min-height: 20px;\">\r\n            </div>\r\n        </div>\r\n    </section>', 1),
(2, 'produkt', 'Produkt', '\r\n        <h2>Piłka do piłki nożnej</h2>\r\n        <img src=\"img/ball.png\" alt=\"piłka do piłki nożnej\" width=\"256\" height=\"256\">\r\n        <p class=\"cena\">19.99zł</p>\r\n        <p>\r\n            <strong>Piękna</strong> biało-czarna piłka do piłki nożnej.\r\n            <em>Wytrzyma</em> każdy celny i niecelny strzał na bramkę.\r\n        </p>\r\n        <h2>Cechy produktu</h2>\r\n        <ul>\r\n            <li>Lekka</li>\r\n            <li>Wytrzymała</li>\r\n            <li>Bezpieczna dla dzieci</li>\r\n        </ul>\r\n        <table>\r\n            <caption>Parametry techniczne</caption>\r\n            <thead>\r\n                <tr>\r\n                    <th scope=\"col\">Parametr</th>\r\n                    <th scope=\"col\">Wartość</th>\r\n                </tr>\r\n            </thead>\r\n            <tbody>\r\n                <tr>\r\n                    <td>Waga</td>\r\n                    <td>420g</td>\r\n                </tr>\r\n                <tr>\r\n                    <td>Materiał</td>\r\n                    <td>Poliuretan</td>\r\n                </tr>\r\n                <tr>\r\n                    <td>Średnica</td>\r\n                    <td>70cm</td>\r\n                </tr>\r\n            </tbody>\r\n        </table>\r\n        <p>\r\n            <a href=\"index.php?idp=kontakt\">Zapytaj o produkt</a>\r\n        </p>\r\n\r\n    ', 1),
(3, 'kontakt', 'Kontakt', '<section>
    <h2>Kontakt</h2>
    <p>Masz pytanie dotyczące produktów? Wypełnij poniższy formularz.</p>
</section>', 1),
(4, 'filmy', 'Filmy', '<section>\r\n<h2>Filmy</h2>\r\n<article class=\"film-pozycja\">\r\n    <h3>EL ACABADO FUNK - MRR</h3>\r\n    <iframe\r\n    src=\"https://www.youtube.com/embed/ukIM4IGGHHA?autoplay=0\"\r\n    title=\"EL ACABADO FUNK - MRR Piosenka\"\r\n    allowfullscreen></iframe>\r\n    <p><a href=\"https://youtu.be/ukIM4IGGHHA?si=L9s0IRoRUZglRVnF\">Sprawdź piosenkę na Youtube</a></p>\r\n</article>\r\n<article class=\"film-pozycja\">\r\n    <h3>Shakira - Waka Waka (This Time for Africa) (The Official 2010 FIFA World Cup™ Song)</h3>\r\n    <iframe\r\n    src=\"https://www.youtube.com/embed/pRpeEdMmmQ0?autoplay=0\"\r\n    title=\"Shakira - Waka Waka (This Time for Africa) (The Official 2010 FIFA World Cup™ Song)\"\r\n    allowfullscreen></iframe>\r\n    <p><a href=\"https://youtu.be/pRpeEdMmmQ0?si=h7EyphK7Dy2d5u5s\">Sprawdź piosenkę na Youtube</a></p>\r\n</article>\r\n<article class=\"film-pozycja\">\r\n    <h3>K\'NAAN - Wavin\' Flag (Coca-Cola Celebration Mix)</h3>\r\n    <iframe\r\n    src=\"https://www.youtube.com/embed/WTJSt4wP2ME?autoplay=0\"\r\n    title=\"K\'NAAN - Wavin\' Flag (Coca-Cola Celebration Mix)\"\r\n    allowfullscreen></iframe>\r\n    <p><a href=\"https://youtu.be/WTJSt4wP2ME?si=XYqkaP4KoJhTmJIA\">Sprawdź piosenkę na Youtube</a></p>\r\n</article>\r\n</section>', 1),
(5, 'szkic', 'Szkic', '<section><h2>Szkic sklepu (wersja robocza)</h2><p>Treść jest w trakcie opracowywania.</p></section>', 0);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
