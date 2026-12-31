# Instrukcja: ewidencja opakowań BDO przy wysyłkach

Instrukcja opisuje przygotowanie zestawienia opakowań dla wysyłki WDT.

## Gdzie znajdują się funkcje BDO

- Aby pracować z konkretną wysyłką, w menu po lewej stronie wybierz: **Logistyka → Wysyłki i dokumenty**.
- Aby uzupełnić dane materiałów opakowaniowych na przyszłość, wybierz: **Produkt → BDO i PPWR → Dane opakowań BDO**.

## Zanim zaczniesz

System liczy opakowania na podstawie receptury produktu oraz dokumentu WZ.

- Produkt musi mieć recepturę.
- Materiał użyty jako opakowanie musi być oznaczony jako **część opakowania**.
- Dla opakowania liczonego w sztukach, np. kartonu, potrzebna jest masa jednej sztuki w gramach.
- Dla materiału liczonego w gramach, np. folii, masa wynika bezpośrednio z receptury. Nie wpisuj wtedy masy jednej sztuki.

## 1. Jak sprawdzić ewidencję dla wysyłki

1. W menu po lewej stronie otwórz **Logistyka → Wysyłki i dokumenty**.
2. W razie potrzeby użyj filtra po kliencie lub dacie.
3. W kolumnie **BDO** sprawdź, co jest przy wysyłce:

   - tylko przycisk **BDO (PDF)** — dane są kompletne.
   - **Braki: X** i przycisk **Uzupełnij** — czegoś brakuje i trzeba to uzupełnić.
   - przycisk **Utwórz BDO** — dla tej wysyłki nie utworzono jeszcze zestawienia.

4. Kliknij **BDO (PDF)**, aby pobrać zestawienie opakowań. Pozycje uzupełnione po wysyłce mają na nim datę uzupełnienia.

## 2. Jak uzupełnić brakujące dane BDO przy wysyłce

1. W menu po lewej stronie otwórz **Logistyka → Wysyłki i dokumenty**.
2. Przy wysyłce ze statusem **Braki** kliknij **Uzupełnij** w kolumnie **BDO**.
3. Jeżeli brakującą recepturę albo dane surowca uzupełniono już w systemie, kliknij **Uzupełnij z bieżących danych**. Kompletne pozycje zostają bez zmian. W przeciwnym razie wybierz w oknie pozycję, którą chcesz poprawić. Zobaczysz produkt, materiał opakowaniowy i informację, czego brakuje.
4. Uzupełnij:

   - **kategorię BDO**,
   - **rodzaj użycia**,
   - **masę jednej sztuki w gramach** — tylko jeśli materiał jest liczony w sztukach.

5. Pole **Zapisz te dane także w kartotece surowca** jest domyślnie zaznaczone.

   Zostaw je zaznaczone, jeśli chcesz używać tych samych danych przy następnych wysyłkach zawierających ten materiał.

6. Jeżeli materiał ma już w kartotece inne dane, system zapyta, czy chcesz je nadpisać.

   - Wybierz **Nadpisz kartotekę**, gdy nowe dane są poprawniejsze.
   - Wybierz **Tylko ta wysyłka**, gdy chcesz poprawić wyłącznie tę jedną wysyłkę, bez zmiany danych surowca.
   - Wybierz **Anuluj**, aby nic nie zapisywać.

7. Kliknij **Zapisz dane BDO**.

Jeśli w wysyłce był tylko jeden brak, oznaczenie **Braki** zniknie. Jeśli braków jest więcej, powtórz czynność dla kolejnej pozycji.

Pozycja **Brak receptury** albo **Brak opakowania w recepturze** nie ma pól do wpisania : najpierw uzupełnij recepturę produktu, potem wróć do okna i kliknij **Uzupełnij z bieżących danych**.

Kolumna **PPWR** działa tak samo : **Braki: X** i **Uzupełnij** pobierają brakujące dane z bieżących profili PPWR surowców (menu **Produkt → BDO i PPWR → Rejestr PPWR**).

## 3. Jak wybrać kategorię BDO

Wybierz materiał, z którego wykonany jest element opakowania:

| Przykład opakowania | Kategoria BDO |
| --- | --- |
| Folia, worek, plastikowa tacka | Tworzywa sztuczne |
| Karton, tektura, papierowa etykieta | Papier i tektura |
| Paleta lub drewniana przekładka | Drewno |
| Butelka lub słoik | Szkło |
| Puszka aluminiowa | Aluminium |
| Stalowa puszka lub element ze stali | Metale żelazne |
| Jeden nierozłączny materiał z kilku warstw | Wielomateriałowe |
| Materiał niewymieniony wyżej | Pozostałe |

Jeżeli dwa elementy można rozdzielić, np. karton i folię, wpisz je jako dwa oddzielne materiały opakowaniowe.

## 4. Jak utworzyć ewidencję dla starszej wysyłki

W menu po lewej stronie otwórz **Logistyka → Wysyłki i dokumenty**. Przy starszej wysyłce możesz zobaczyć przycisk **Utwórz BDO**.

1. Kliknij **Utwórz BDO**.
2. Przeczytaj komunikat ostrzegawczy.
3. Potwierdź tylko wtedy, gdy akceptujesz wyliczenie z danych, które są w systemie teraz.

PDF tak utworzonej ewidencji mówi, że powstała z danych bieżących, a nie z dnia wysyłki.

## 5. Jak poprawić dane materiałów przed kolejną wysyłką

1. W menu po lewej stronie wybierz **Produkt → BDO i PPWR → Dane opakowań BDO**.
2. Lista pokazuje produkty i materiały, którym brakuje danych.
3. Kliknij **Uzupełnij dane BDO** przy wybranym materiale.
4. Wpisz kategorię, rodzaj użycia oraz — jeśli materiał jest liczony w sztukach — masę jednej sztuki.
5. Zapisz.

To rozwiązanie jest dobre, gdy chcesz poprawić dane raz, zanim utworzysz kolejne wysyłki.

## 6. Najczęstsze komunikaty

| Komunikat | Co zrobić |
| --- | --- |
| Brak receptury | Poproś osobę odpowiedzialną za produkt o uzupełnienie receptury. |
| Brak elementu opakowania w recepturze | Sprawdź, czy materiał opakowaniowy jest dodany do receptury i oznaczony jako część opakowania. |
| Brak kategorii BDO | Wybierz kategorię materiału. |
| Brak rodzaju użycia | Wybierz jednorazowe albo wielokrotnego użytku. |
| Brak masy jednej sztuki | Dla kartonu, palety itp. wpisz masę jednej sztuki w gramach. |

## Dobra praktyka

- Uzupełniaj dane opakowania od razu, gdy pojawia się nowy karton, folia lub paleta.
- Jeśli nie znasz masy opakowania, poproś o dane osobę odpowiedzialną za zakupy, technologię lub dostawcę opakowania.
- Przed wysłaniem zestawienia sprawdź, czy przy wysyłce nie ma już oznaczenia **Braki**, i pobierz PDF.
- W przypadku starszych wysyłek zwracaj uwagę na informację o danych bieżących na PDF.
- Raporty BDO i PPWR nie obejmują opakowań transportowych (palety, folia stretch, taśmy, pasy) ani dostaw zastępczych z reklamacji : raport pokazuje ostrzeżenie.

> Zestawienie w systemie jest praktycznym dokumentem pomocniczym do ewidencji. Sposób rozliczenia w BDO warto potwierdzić z osobą odpowiedzialną za rozliczenia środowiskowe lub księgowość.
