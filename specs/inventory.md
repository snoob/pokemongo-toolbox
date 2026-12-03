# Inventaire — `app:inventory:*`

## Question

« Quels Pokémon je garde pour chaque ligue, ce que je tiens là vaut-il mieux, et
lesquels un échange peut-il encore améliorer ? » `app:pvp:rank` consulte l'inventaire pour
dire ce qu'on garde déjà d'imbattable (`specs/pvp-rank.md`, « Déjà gardé »).

```bash
app:inventory:add <pokemon> <league> <ivs|rang>[@pc] [-s] [-u] [-a compte]
app:inventory:add minidraco great 0/15/15
app:inventory:add minidraco great 6@815          # rang 6, refusé si Draco dépasse 1500
app:inventory:add draco great 2/15/15 -u         # remplace le Draco gardé, s'il est moins bon
app:inventory:add draco -u                       # fait évoluer le Minidraco gardé
app:inventory:list [-l great …] [--floor=best] [-u] [--format=json]   # alias inventory
app:inventory:remove [pokemon] [league] [ivs|rang] [-s] # comme add (un @pc est ignoré) ; choix aux flèches
```

L'argument `pokemon` de `app:inventory:add` se résout comme celui de `app:pvp:rank`,
correction des fautes comprise, et se complète de la même façon avec Tab
(`specs/pvp-rank.md`, « Tab complète le nom dans le shell ») ; `league` se complète
aussi.

## Une ligue par ajout

La ligue est un **argument** obligatoire, une seule (décision 123). Monté, un Pokémon
n'entre que dans une ligue, à cause du PC ; le garder pour deux (un Minidraco pas encore
monté, ou Super et Mega Super qui plafonnent toutes deux à 1500) se fait en l'ajoutant
deux fois. `app:inventory:list` garde son `-l`, facultatif et répétable : c'est un filtre.

## IVs ou rang

Le troisième argument est **soit les trois IVs** (`0/15/15`, mêmes séparateurs que
`app:pvp:rank`), **soit un rang** : un nombre seul, sans séparateur, de 1 à 4096. Le
joueur qui note le rang dans le surnom du Pokémon n'a pas à le réévaluer. Pas de `#` :
en début de mot, le shell le prend pour un commentaire et avale la suite sans un mot.

Le rang est celui **de la forme que l'inventaire retient** dans la ligue (« Classer une
entrée »), au plafond 50 : le nombre qu'affiche ensuite `list`, et celui du tableau de
cette forme dans `app:pvp:rank` sans `--best-buddy`. Un Minidraco en Super se donne par
son rang en Draco. Les égalités de produit de stats étant départagées (les IVs les plus
hauts d'abord), un rang désigne un seul spread. On garde les IVs dans le fichier, jamais
le rang : une mise à jour des données ne fausse rien de ce qui est gardé. Un rang hors
du classement, ou une forme qui ne peut pas passer sous le plafond, est refusé.

La sortie de l'ajout montre les IVs retrouvés et la forme qui a servi : un rang pris
dans un autre outil, ou pour une autre forme, se voit tout de suite.

## Vérifier par le PC

Le PC affiché en jeu par la forme en main suit facultativement les IVs ou le rang, après
`@` (`0/15/15@815`, `6@815`, ou `6@cp815`), comme dans `app:pvp:rank` (décisions 131
et 132). Les IVs étant
connus, le PC donne le niveau (le plus bas s'il y en a deux, jusqu'au niveau 51). Évoluer
garde le niveau : si la forme retenue y dépasse le plafond de la ligue, l'ajout est
**refusé**, rien n'est écrit. Un Minidraco trop monté pour faire un Draco de Super ne
s'ajoute pas en Super. Aucun niveau ne donnant ce PC → refus aussi : les IVs ou le PC
sont faux, ce qui attrape au passage un rang mal noté. Sans plafond (Master), seule
cette cohérence est vérifiée. Une méga est vérifiée sur la forme dont elle évolue, celle
qui s'inscrit : le jeu ne la réduit au plafond qu'une fois méga-évoluée (décision 130). Le PC n'est pas gardé : il change à chaque montée.

## Comptes

Chaque compte du jeu a son inventaire, numéroté à part : un fichier
`inventory/<compte>.json`. `-a, --account` le choisit, sinon le réglage
`global.account` (que `switch` change), sinon le compte `default`. Le nom passe en minuscules (le jeu ignore la casse des noms de
dresseur) et se limite à ce qui peut nommer un fichier.

L'ajout ne prend pas de `--floor` (décision 110) : peser un plancher se fait avec
`app:pvp:rank`, et des IVs inconnus (`15/x/14`) n'y sont pas acceptés.

## Modèle

Une **entrée** = une forme (l'id porte l'obscur), des IVs complets, **une ligue**, une
date. Le même Pokémon gardé pour deux ligues fait deux entrées : chaque ligue est une
équipe, et chaque Mega Edition est une ligue à part entière. Chaque entrée porte un numéro, jamais
réutilisé après une suppression ; il reste dans le fichier et la sortie JSON, mais ne
s'affiche plus (décision 124) : le joueur désigne un Pokémon par ce qu'il lit en jeu. Même forme, mêmes IVs, même ligue → refusé (doublon).

## Classer une entrée

Une entrée est classée comme **la forme de sa famille que sa ligue classe le mieux**
(rang d'espèce de pvpoke), pas comme sa dernière évolution : un Minidraco gardé en Super
compte comme Draco, en Hyper comme Dracolosse. Une méga n'est candidate qu'en Mega
Edition. Puis ses IVs sont classés comme cette forme, au plafond 50. `InventoryRanker`
garde chaque classement de 4096 spreads en mémoire le temps d'une commande : une famille
ne se calcule qu'une fois par ligue.

## Lister

`list` groupe par ligue (dans l'ordre de `League::cases()`), puis trie chaque ligue par
**rang d'espèce** de la forme retenue (les meilleures espèces de la ligue d'abord), puis
par **rang d'IV** comme cette forme ; une forme non classée ou un spread qui ne passe pas
sous le plafond descend en bas de sa ligue. À rangs égaux (le plus souvent deux Pokémon
de la même famille, comptés comme la même forme), **l'ordre alphabétique** du nom affiché
départage, dans la langue d'affichage, sans compter accents ni majuscules. Ce dernier
départage se fait à l'affichage (`InventoryOrder`) : le handler ne connaît pas les noms.

## Ce qu'un échange peut encore améliorer — plancher et `-u`

Question (issue #1) : « Parmi ce que je garde, lesquels un échange peut-il encore
améliorer, avec quelle chance, et lesquels sont finis ? » `check` y répondait à part ;
`list` y répond désormais seul (décision 137).

- **`--floor`** : le plancher de l'échange envisagé, comme `app:pvp:rank` (entier ou
  alias `best`, `lucky`…). Pas de raccourci : `-f` est `--format` partout. **`-l`**,
  répétable : les ligues à lister. Par défaut, les deux viennent de **`pvp.floor`** et
  **`pvp.league`**, ce que demande le wizard (décisions 125 et 137, `specs/settings.md`).
- **Peser une entrée** : classée comme dans l'inventaire (forme retenue, plafond 50), elle
  est comparée à **chaque spread dont les trois IVs sont ≥ plancher** et qui passe sous
  le plafond. Un échange tire chaque IV uniformément du plancher à 15 : ces spreads sont
  équiprobables, et la part de ceux dont le stat product est **strictement** supérieur
  est la **chance qu'un échange fasse mieux** (`TradeOdds`, `IvRanking::tradeOdds`).
  Une égalité ne bat pas : les deux sont interchangeables en jeu, comme pour l'ordre du
  classement. Une capture sauvage sous le plancher peut être finie.
- **La colonne**, titrée du plancher (« Floor best (5) ») : un **✓** vert quand aucun
  spread du plancher ne bat l'entrée ; sinon la chance, en « 1/x » (un échange sur x fait
  mieux, arrondi), et le nombre de spreads qui la battent (« 1/121 · 11 better »), **en
  jaune** plus rare qu'1/10 (`TradeOdds::LONG_SHOT`) : un
  échange peut mieux faire, mais rarement assez pour sa Poussière. Pas de rouge : il dit
  une erreur ailleurs dans l'outil (décision 136). Une entrée qui ne se pèse pas (forme
  inconnue, hors plafond, plancher qui ne laisse rien sous le plafond) a une cellule
  vide. Sans plancher, ou plancher nul, pas de colonne : elle répéterait le rang d'IV.
  Le meilleur spread du plancher, à chercher, n'y est pas : `pvp` le donne (« best above
  floor 5 »), et le JSON l'a.
- **`-u, --upgradable`** ne garde que les entrées qu'un échange peut encore battre,
  comme `-u` d'`add` remplace par mieux. Sans plancher, ou plancher nul : erreur (code
  2), la question n'a pas de sens. Rien à améliorer : un message vert, code 0.
- **JSON** : `beatenWithinFloor`, `spreadsWithinFloor` et `bestWithinFloor` (`iv`,
  `position`) sur chaque entrée ; `null` sans plancher ou quand elle ne se pèse pas.

## Retirer

`remove` prend **les arguments de `add`**, tous facultatifs, chacun réduisant la
recherche : Pokémon, ligue, IVs ou rang (lu comme à l'ajout, ce qui demande Pokémon et
ligue — l'ordre des arguments les impose). Un nom seul trouve aussi la forme obscure ;
`-s` ne garde que l'obscure. Une seule entrée trouvée → retirée, sans confirmation : le
message la nomme, et la rajouter suffit à défaire. Plusieurs → choix aux flèches
(`laravel/prompts`, tapé hors terminal comme le wizard), dans l'ordre de `list` ; sans
interaction (`-n`), la liste est affichée et rien n'est retiré (code 1). Rien → erreur.
Sans argument, le choix porte sur tout l'inventaire du compte.

Une entrée se décrit sans son numéro : « Dratini 0/15/15, Great League — IVs #6 as
Dragonair », au choix comme au message de retrait (`KeptPokemonLabel`).

## Une seule fois chaque Pokémon par ligue — `-u, --upgrade`

Question : « J'ai fait évoluer ce que je garde, ou j'en ai trouvé un meilleur : comment le
remplacer sans garder les deux ? » (décision 133).

Deux entrées d'**une même ligue** sont **liées** quand l'une peut devenir l'autre (ou est
la même forme) : Minidraco et Draco le sont, Mentali et Noctali non (deux branches), un
Draco obscur et un Draco non plus (l'id porte l'obscur). Deux entrées liées se comparent
**comme la forme retenue de la plus évoluée** (« Classer une entrée »), que les deux
peuvent atteindre : un Minidraco gardé en Super contre un Dracolosse ajouté se comparent
en Dracolosse. Mieux = un rang d'IV plus petit ; une forme qui ne passe pas sous le
plafond est classée derrière tout.

Ce que l'on ajoute, par rapport à chaque entrée liée déjà gardée :

| Ajouté | Sans `-u` | Avec `-u` |
|---|---|---|
| Même forme, mêmes IVs | doublon refusé | doublon refusé |
| Même forme, meilleur | refusé, `-u` suggéré | remplace |
| Même forme, pas meilleur | refusé, sans suggestion | refusé |
| Forme au-dessus, mêmes IVs | refusé, `-u` suggéré | **évolue** : remplace |
| Forme au-dessus, meilleur | refusé, `-u` suggéré | remplace |
| Forme au-dessus, pas meilleur | refusé, sans suggestion | refusé |
| Forme en dessous, meilleur | ajouté à côté, `-u` suggéré | remplace |
| Forme en dessous, pas meilleur | ajouté à côté, avec un avertissement | refusé |

- **On ne recule jamais** : `-u` ne remplace que par mieux, ou par le même Pokémon
  évolué (mêmes IVs, forme au-dessus). Il n'y a ni `--force` ni moyen de garder deux
  Pokémon liés de la même forme : `remove` puis `add` le fait, si un jour il le faut.
- **La forme en dessous s'ajoute sans `-u`** : un Minidraco attrapé quand on garde déjà un
  Dracolosse est un autre Pokémon, à monter plus tard. L'avertissement donne les deux
  rangs comme la forme comparée.
- **Plusieurs entrées liées** (un inventaire d'avant cette règle, ou des formes en
  dessous ajoutées à côté) : avec `-u`, l'ajout doit battre ou faire évoluer **chacune**,
  et les remplace toutes ; sinon refus, qui nomme celles qu'il ne bat pas. Sans `-u`, le
  refus ne suggère `-u` que si `-u` réussirait.
- **`-u` sans entrée liée** : erreur, rien à améliorer.
- **Évoluer au-delà de la forme retenue** est permis : l'inventaire suit ce que le joueur
  a en main. Un Minidraco #33 (en Draco) de Super remplacé par un Dracolosse se classe
  ensuite en Dracolosse, ou ne passe plus sous le plafond ; la sortie le montre.
- Le refus nomme chaque entrée liée comme le fait `remove` (`KeptPokemonLabel`), avec le
  rang de l'ajout comme la même forme. Rien n'est écrit.
- La sortie de `-u` nomme ce qui est remplacé, avant et après : « Upgraded Dratini 0/15/15
  → Dragonair 0/15/15, Great League ». Défaire : `remove` puis `add`.

### Faire évoluer sans retaper — `add <pokemon> [league] -u`

Avec `-u`, la ligue et les IVs deviennent facultatifs. Sans IVs, `add draco -u` cherche,
dans la ligue donnée ou dans toutes, les entrées d'une forme **en dessous** qui peuvent
devenir Draco (`-s` pour l'obscur) : une seule → elle évolue, IVs gardés ; plusieurs →
choix aux flèches comme `remove`, et sans interaction (`-n`) la liste est affichée et rien
n'est écrit (code 1) ; aucune → erreur. Sans IVs, pas de `@pc` : le PC se vérifie en
tapant les IVs (`add draco great 0/15/15@1490 -u`). Sans `-u`, ligue et IVs restent
obligatoires (code 2).

## Stockage

Un fichier JSON versionné (`InventoryDocument`), lu et écrit par `JsonDocumentFile`,
commun aux réglages (décision 113) : écriture dans un fichier temporaire au nom aléatoire
puis renommage (`Filesystem::dumpFile`), dossier créé en 0775. Un fichier illisible est une **erreur**, jamais un inventaire vide : la
sauvegarde suivante effacerait ce que le joueur a gardé. Une forme que les données du
jeu ne connaissent plus reste listée, signalée, plutôt que de faire échouer la commande.

## Tests attendus

- Ajout : par IVs, par rang (lu comme la forme retenue : `0/15/15` est le rang 6 de Draco
  en Super), rang d'une forme qui ne passe pas sous le plafond refusé ; un `@pc` qui laisse
  l'évolution sous le plafond accepté (Minidraco 0/15/15 à 815 PC : Draco à 1490),
  au-dessus refusé sans rien écrire (822 PC : 1502), PC qu'aucun niveau ne donne refusé,
  ligue sans plafond qui ne vérifie que la cohérence ; doublon refusé, même avec `-u`.
- `-u` : même forme meilleure refusée sans `-u` avec suggestion, remplacée avec ; moins
  bonne refusée avec et sans `-u`, sans suggestion ; forme au-dessus aux mêmes IVs refusée
  sans `-u`, évoluée avec ; forme au-dessus moins bonne refusée ; forme en dessous ajoutée
  à côté avec avertissement, ou suggestion quand elle est meilleure, et remplaçante avec
  `-u` seulement si meilleure ; une autre branche, l'obscur ou une autre ligue ne sont pas
  liés ; `-u` sans entrée liée refusé ; deux entrées liées toutes remplacées ; évoluer
  au-delà de la forme retenue la classe comme sa nouvelle forme ; `add draco -u` sans IVs
  fait évoluer la seule entrée en dessous, choisit parmi plusieurs, liste sans rien écrire
  avec `-n`, échoue sans aucune ; sans `-u`, ligue ou IVs manquants refusés.
- Liste : par ligue, rang d'espèce puis rang d'IV ; à rangs égaux, l'ordre alphabétique
  dans la langue d'affichage (Haunter avant Raichu, Raichu avant Spectrum).
- Retrait : les trois arguments désignent une entrée ; plusieurs correspondances
  choisies (tapé hors terminal) ou, avec `-n`, listées sans rien retirer ; un nom seul
  trouve aussi l'obscur, `-s` seulement l'obscur ; rien ne correspond → erreur.
- Échange (`list` sous un plancher, `-u`) : le meilleur spread du plancher n'est battu par rien ; une entrée sous
  le plancher est pesée contre les spreads du plancher (nombre, meilleur) ; une égalité
  ne bat pas ; plancher et ligues pris de `pvp.floor` / `pvp.league`, `--floor` tapé
  l'emporte ; plancher nul refusé ; forme inconnue non pesée ; inventaire vide : un
  message, code 0.
