# 5. Le web et la console

## Deux entrées, un seul métier

Un **adaptateur d'entrée** reçoit une demande de l'extérieur et appelle un cas d'usage. Le projet en a deux sortes : les contrôleurs, dans `src/Infrastructure/Web/`, et les commandes, dans `src/Infrastructure/Console/`.

| Action | Web | Console | Cas d'usage |
|---|---|---|---|
| Chercher | [SearchController](../../src/Infrastructure/Web/SearchController.php) | [SearchRoomsCommand](../../src/Infrastructure/Console/SearchRoomsCommand.php) | [SearchAvailability](../../src/Application/SearchAvailability.php) |
| Voir l'offre | [BookingController](../../src/Infrastructure/Web/BookingController.php) | | [QuoteStay](../../src/Application/QuoteStay.php) |
| Réserver | le même | [CreateBookingCommand](../../src/Infrastructure/Console/CreateBookingCommand.php) | [BookRoom](../../src/Application/BookRoom.php) |
| Revoir | le même | | [ViewBooking](../../src/Application/ViewBooking.php) |
| Annuler | le même | [CancelBookingCommand](../../src/Infrastructure/Console/CancelBookingCommand.php) | [CancelBooking](../../src/Application/CancelBooking.php) |

Chaque entrée fait trois choses, et rien d'autre : **lire** la saisie, **appeler** le cas d'usage, **afficher** la réponse. La commande d'annulation tient en quelques lignes :

```php
try {
    $booking = ($this->cancelBooking)(Formats::parseReference($reference));
} catch (Refusal $refusal) {
    $io->getErrorStyle()->error(RefusalMessages::for($refusal));

    return Command::FAILURE;
}
```

[SameResultTest](../../tests/Infrastructure/SameResultTest.php) réserve par le web, puis par la console, et compare les deux lignes en base. Seule la référence diffère, car l'horloge du test est arrêtée.

[InstallHotelCommand](../../src/Infrastructure/Console/InstallHotelCommand.php) est à part. Elle remplit les tables des chambres et n'a pas de cas d'usage, car aucune règle n'est en jeu.

## Une double validation

La saisie est vérifiée deux fois, et ce n'est pas un doublon : les deux contrôles ne répondent pas à la même question.

| | Question | Exemple | Où |
|---|---|---|---|
| **La forme** | Est-ce lisible ? | `2027-02-30` n'est pas une date | [SearchType](../../src/Infrastructure/Web/Form/SearchType.php) pour le web, [ConsoleInput](../../src/Infrastructure/Console/ConsoleInput.php) pour la console |
| **La règle** | Est-ce permis ? | Un séjour de 31 nuits | [Stay](../../src/Domain/Stay.php), pour tout le monde |

Si les règles n'étaient que dans le formulaire, la console pourrait réserver un an de séjour. Si la forme n'était vérifiée que par le métier, il devrait lire du texte, ce qui n'est pas son travail.

**Une date corrigée en silence est pire qu'une erreur.** PHP seul transforme le 30 février en 2 mars : la personne réserverait un autre jour sans le savoir. [Formats](../../src/Infrastructure/Formats.php) lit donc la date, la réécrit et compare :

```php
return false !== $date && $date->format('Y-m-d') === $typed ? $date : null;
```

Essayez, site démarré : `http://127.0.0.1:8080/?arrivee=2027-02-30&depart=2027-03-15&personnes=2` répond « Date d'arrivée invalide. », avec le statut 422.

## Du refus au message

Le métier lève un refus sans texte ([fiche 2](02-le-domaine.md#les-refus)). [RefusalMessages](../../src/Infrastructure/RefusalMessages.php) le traduit, pour le web et pour la console.

### La liste des refus

| Refus | Message |
|---|---|
| `AlreadyCancelled` | Cette réservation est déjà annulée. |
| `ArrivalInPast` | L’arrivée ne peut pas être dans le passé. |
| `ArrivalTooFar` | L’arrivée doit être dans un an au plus tard. |
| `BookingNotFound` | Aucune réservation ne porte cette référence. |
| `CancellationTooLate` | Il est trop tard pour annuler : la limite était à 15 h, heure de Paris, deux jours avant l’arrivée. |
| `DepartureNotAfterArrival` | Le départ doit être après l’arrivée. |
| `InvalidGuestName` | Le nom doit compter de 2 à 100 caractères, sur une ligne et sans caractère invisible. |
| `NoGuest` | Indiquez au moins une personne. |
| `NoRoomLeft` | Il n’y a plus de chambre libre dans cette catégorie à ces dates. Lancez une nouvelle recherche aux mêmes dates. |
| `StayTooLong` | Un séjour compte 30 nuits au plus. |
| `TooManyGuests` | Il y a trop de personnes pour cette catégorie de chambre. |
| `UnknownCategory` | Cette catégorie de chambre n’existe pas. |

Trois refus viennent d'`Application` : `BookingNotFound`, `NoRoomLeft` et `UnknownCategory`. Ils ne parlent pas d'une règle, mais de ce qu'un port a répondu. Ils étendent la même classe, et les entrées les attrapent d'un seul coup.

Deux détails qui comptent :

- **Une panne n'est pas un refus.** Pour toute autre exception, `RefusalMessages` la relance. Une base arrêtée doit donner une erreur 500, et non une phrase rassurante.
- **Un refus sans message fait échouer un test.** [RefusalMessagesTest](../../tests/Infrastructure/RefusalMessagesTest.php) parcourt les fichiers de refus : en ajouter un oblige à l'expliquer.

### Ce que chaque entrée ajoute

Le même refus ne se présente pas pareil. Sur le web, une réservation refusée donne un **statut HTTP** :

| Situation | Statut |
|---|---|
| Plus de chambre libre | 409, conflit |
| Catégorie ou référence inconnue | 404 |
| Autre refus, ou saisie illisible | 422 |
| Trop d'envois | 429 |

Quand un nom est refusé et que la dernière chambre vient de partir, c'est 409 qui l'emporte : corriger le nom ne servirait à rien.

Le contrôleur de recherche place en plus le message à côté du champ à corriger. En console, tout refus part sur la sortie d'erreur, avec le code 1 : un script peut ainsi savoir que la commande a échoué. Ces choix sont propres à chaque entrée, donc ils restent dans l'infrastructure.

## Ce que le web doit protéger

Ces protections ne concernent pas le métier. Elles restent dans l'infrastructure.

- **Le formulaire d'un autre site.** Une page piégée pourrait envoyer notre formulaire à la place de la personne : c'est une attaque **CSRF**. Symfony compare l'origine de l'envoi à l'adresse du site, sans session ([csrf.yaml](../../config/packages/csrf.yaml)).
- **La référence dans l'adresse.** Elle donne accès à la réservation. L'en-tête `Referrer-Policy: same-origin`, posé par le [Caddyfile](../../docker/Caddyfile), évite de l'envoyer à un autre site. La page n'est ni gardée en cache, ni indexée.
- **La référence dans les journaux.** Un journal est lu par plus de monde qu'une réservation. [RedactSecrets](../../src/Infrastructure/Logging/RedactSecrets.php) la remplace par « … », et retire le nom.
- **Un contenu ajouté à la page.** Twig neutralise déjà les noms saisis. En second rempart, l'en-tête `Content-Security-Policy` du même Caddyfile interdit tout au navigateur, sauf la feuille de style du site, l'icône vide et l'envoi de formulaires vers le site.
- **Les envois en masse.** `#[RateLimit]` limite les envois par adresse IP ([rate_limiter.yaml](../../config/packages/rate_limiter.yaml)).

## Ce qui empêche une entrée de tricher

Un contrôleur a techniquement le droit de lire la base : il est dans l'infrastructure, comme elle. Deptrac ne dirait rien. [EntryPointsTest](../../tests/Infrastructure/EntryPointsTest.php) ferme cette porte pour les dossiers `Web/` et `Console/` : aucune entrée n'y nomme un port, une entité ou Doctrine. Deux exceptions, écrites dans le test : l'installation de l'hôtel, et le contrôle de santé qui demande si la base répond.

## À retenir

- Une entrée lit, appelle et affiche.
- La forme se vérifie à l'entrée, la règle se vérifie dans le métier.
- Le métier nomme le refus, l'infrastructure trouve les mots.
- Une panne ne doit jamais ressembler à un refus.
