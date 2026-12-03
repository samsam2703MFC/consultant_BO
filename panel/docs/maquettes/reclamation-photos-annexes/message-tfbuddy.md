# Message au développeur de TF Buddy (03/12/2026)

Les pièces jointes d'une réclamation matière ne sont pas gardées par le panel (voir `LISEZMOI.md`). Le contrat de la
route n'est pas publié (le Swagger la liste sans corps ni réponse) : ce message le demande. Polonais, puis traduction.

## PL

**Temat : Reklamacje materiałowe — załączniki się nie zapisują (POST /material-complaints/{id}/attachments)**

Cześć,

tworzymy reklamacje materiałowe przez API, kontem konsultanta (cockpit L'Atelier By) :

1. `POST /api/v1/material-complaints` — działa, zwraca `inserted_id`.
2. `POST /api/v1/material-complaints/{id}/attachments` — `multipart/form-data`, pola `attachments[0]`, `attachments[1]`
   (image/jpeg, ok. 185 KB każde). Odpowiedź : HTTP 200, treść `null`.
3. `POST /api/v1/material-complaints/{id}/finalize-export` — HTTP 200, treść `null`.

Mimo 200 załączniki się nie zapisują : reklamacja 62 (CMP-2-4062EA93D18B702C, sklep 2, Corbais) ma `attachments: []`
zarówno w `GET /consultant/shops/material-complaints`, jak i w `GET /shops/2/material-complaints`. Wysłaliśmy dwa razy,
wynik ten sam. Reklamacje z września i października (np. 52, sklep 3) mają załączniki, więc sama funkcja działa.

Pytania :
1. Jaki jest dokładny kontrakt `POST /material-complaints/{id}/attachments` : nazwa pola (`attachments[]` ?
   `attachment` ? `files[]` ?), dozwolone typy, maksymalny rozmiar, limit liczby plików ?
2. Czy przy tworzeniu reklamacji trzeba wysłać `contains_attachments = 1` (tak robi TFB-Kitchen) ? Co dokładnie robi
   to pole — czy reklamacja czeka z eksportem do dostawcy, aż wywołamy `finalize-export` ?
3. Do czego służy `finalize-export` i kiedy trzeba go wywołać ?
4. Czy konto konsultanta może dodawać załączniki, czy tylko konto sklepu ?
5. Czy da się dodać załączniki do reklamacji 62, utworzonej bez `contains_attachments` ?

Prośba : gdy żaden plik nie zostanie zapisany, endpoint mógłby zwracać błąd 4xx z opisem zamiast 200 `null`.

Przy okazji : w TFB-Kitchen `ApiClient::postMultipart` pomija pliki w postaci tablicy (`$_FILES['attachments']` z
`name[]`, `error[]`… — `error` jest tablicą, więc warunek `!== UPLOAD_ERR_OK` zawsze je odrzuca). Kuchnia też nie wysyła
więc żadnego zdjęcia do reklamacji.

Dzięki !

## FR (traduction)

**Objet : Réclamations matière — les pièces jointes ne sont pas gardées (POST /material-complaints/{id}/attachments)**

Nous créons des réclamations par l'API avec le compte consultant : la création marche ; l'envoi des photos
(`attachments[0]`, `attachments[1]`, JPEG d'environ 185 Ko) et `finalize-export` répondent 200 avec un corps `null` ;
la réclamation 62 n'a aucune pièce jointe, côté consultant comme côté boutique, après deux envois. Celles de septembre
et d'octobre (la 52, Gosselies) en ont : la fonction marche ailleurs.

Questions : le contrat exact de la route (nom du champ, types, taille, nombre) ; faut-il `contains_attachments = 1` à la
création, et la réclamation attend-elle `finalize-export` pour partir chez le fournisseur ; à quoi sert `finalize-export` ;
le compte consultant peut-il joindre des fichiers, ou seulement celui de la boutique ; peut-on encore joindre des photos
à la 62. Demande : une erreur 4xx plutôt que 200 `null` quand rien n'est gardé. Au passage : l'app cuisine n'envoie
aucune photo non plus (son `postMultipart` saute les fichiers multiples).
