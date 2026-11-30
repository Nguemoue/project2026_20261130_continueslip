# continueslip

Le continue qui ne saute pas la boucle.  
The continue that does not skip the loop.

```text
foreach (['ok', 'banned', 'ok2'] as $user) {
    switch ($user) {
        case 'banned':
            continue;
    }
    $sent[] = $user;
}

continue    → ["ok","banned","ok2"]
continue 2  → ["ok","ok2"]
```

Dans un `switch`, `continue` est un `break`. La boucle ne saute pas. Le compte `banned` reçoit quand même le mail. PHP le dit tout haut :

```text
Warning: "continue" targeting switch is equivalent to "break". Did you mean to use "continue 2"?
```

`continueslip` est un scanner **sans dépendance** qui lit le PHP et montre la ligne. Il n'exécute pas le projet.

```bash
php continueslip.php --prove
php continueslip.php src/
```

```text
Preuve, sur ce PHP 8.3.37 :

  continue    → ["ok","banned","ok2"]
  continue 2  → ["ok","ok2"]

  banned est dans la liste. continue 2 le retire.
```

```text
continueslip — le continue qui ne saute pas la boucle

examples/buggy.php
  HIGH    switch-continue    12  continue;
          continue vise le switch, pas la boucle. PHP le traite comme un break : le code placé après le switch tourne encore.
          → Pour sauter cette itération de foreach (ligne 9) : continue 2.
  HIGH    switch-continue    92  continue 2;
          continue 2 vise le switch, pas la boucle. PHP le traite comme un break : le code placé après le switch tourne encore.
          → Pour sauter cette itération de foreach (ligne 87) : continue 3.

  … 7 findings dans examples/buggy.php. Le for, le while, le do et la syntaxe alternative y sont aussi.
```

Code de sortie `1` dès qu'un finding `high` est là. Branchable en CI.

---

## Pourquoi ce bug est réel

Ce n'est pas un coin de manuel. C'est le `foreach` des utilisateurs, le `switch` sur le rôle, et le `continue` écrit pour sauter un banni. Le `continue` sort du `case`. Le code **après** le `switch` tourne.

```php
foreach ($users as $user) {
    switch ($user->role) {
        case 'banned':
            continue; // cru sauter l'utilisateur
    }
    sendMail($user); // le banni reçoit le mail
}
```

Le correctif est un niveau plus haut. `continue 2` vise la boucle, pas le switch :

```php
foreach ($users as $user) {
    switch ($user->role) {
        case 'banned':
            continue 2;
    }
    sendMail($user);
}
```

`examples/fixed.php` rejoue la liste et affiche `["ok","ok2"]`.

| Écriture | Ce qui arrive vraiment |
| --- | --- |
| `continue` dans un `switch` | équivaut à `break`. La boucle continue **après** le switch |
| `continue 2` avec un seul `switch` dans le `foreach` | saute l'itération. C'est le correctif |
| `continue 2` avec **deux** `switch` imbriqués | vise encore un switch. Il faut `continue 3` |
| `continue` dans un `foreach`, sans switch autour | saute vraiment l'itération |
| `continue` dans une closure | ne voit pas le `foreach` du dehors. `continue 2` y est une erreur fatale |

Même forme en syntaxe alternative (`foreach ():` / `endforeach`, `switch ():` / `endswitch`), dans `for`, `while` et `do { } while`.

## Installation

PHP **8.1+**. Rien à `composer require`.

```bash
git clone https://github.com/Nguemoue/project2026_20261130_continueslip.git
cd project2026_20261130_continueslip
php continueslip.php --self-test
php continueslip.php --lang=fr chemin/vers/src
```

## Usage

```bash
php continueslip.php [options] <fichier-ou-dossier>...
```

| Option | Effet |
| --- | --- |
| `--lang=fr` ou `--lang=en` | Langue des messages. Défaut : `en`, ou `fr` si `LANG` commence par `fr`. |
| `--json` | Sortie JSON pour la CI |
| `--min=high` | Seuil : `high` (défaut), `medium`, `low` |
| `--ignore=regle,regle` | Tait des règles |
| `--no-color` | Pas d'ANSI |
| `--prove` | Montre le bug sur **ce** PHP |
| `--self-test` | Joue les fixtures du dépôt |

Une ligne qui contient le commentaire `continueslip:ignore` est sautée.

Dossiers ignorés à la marche : `vendor/`, `node_modules/`, `.git/`. Un fichier passé explicitement est lu quand même. Extensions : `.php`, `.phtml`, `.inc`.

### Règles

| Règle | Niveau | Exemple |
| --- | --- | --- |
| `switch-continue` | high | `continue` (ou `continue 2`) dont la cible est un `switch`, alors qu'une boucle est autour |
| `switch-break` | medium | `continue` dans un `switch` sans boucle dans la fonction. Passe `--min=medium` |
| `continue-level` | medium | `continue 0`, toujours invalide |

`break` n'est pas signalé. `continue 2` qui tombe bien sur un `foreach` non plus.

Ce n'est pas PHPStan.

- Les boucles **sans accolades** ne sont pas comptées. `foreach ($rows as $row) switch ($row) { continue; }` est vu comme un switch seul (`medium`).
- `continue $n` ou `continue (1 + 1)` : niveau non littéral, on se tait.
- Un `continue 5` qui dépasse les boucles vues est ignoré : la boucle manquante est peut-être hors de ce que le scan suit.
- Une closure est une autre fonction. Le `foreach` du dehors n'existe pas pour son `continue`.

## Pour partager

> `continue` dans un `switch` est un `break`.  
> `["ok","banned","ok2"]` avec `continue`. `["ok","ok2"]` avec `continue 2`.  
> PHP : « "continue" targeting switch is equivalent to "break". Did you mean to use "continue 2"? »  
> Scanner sans dépendance : `php continueslip.php src/`

## Vérifier

```bash
php continueslip.php --self-test
php examples/fixed.php
php continueslip.php --prove
```

Le self-test exige `["ok","banned","ok2"]` puis `["ok","ok2"]` sur la machine qui le lance, le warning PHP, les lignes de `examples/buggy.php`, le silence de `examples/safe.php`, de `examples/fixed.php` et de `continueslip.php`, et que `examples/vendor/` ne soit pas lu.

## Licence

MIT.
