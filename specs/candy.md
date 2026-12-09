# Bonbons XL — `app:candy:info`

## Question

« Ce Pokémon, je l'échange ou je le transfère pour avoir un Bonbon XL ? Et combien m'en
donne sa capture ? »

Cette saison, aucun bonus ne garantit de Bonbon XL à l'échange : un échange n'en donne
qu'au hasard, selon la distance entre les lieux de capture, alors qu'un transfert en donne
d'autant plus souvent que le Pokémon est haut niveau. Sous le niveau 15 l'échange local
paie mieux, à partir de 15 le transfert.

```bash
app:candy:info                   # alias : candy
app:candy:info <pokemon>         # + ses XL garantis, les PC par tranche et de bascule
app:candy:info <pokemon> 1/15/14@1478   # + son niveau, et échanger ou transférer
app:candy:info --format=json
```

Hors périmètre de cette itération : les raids et le Super Bonbon XL ; un bonus de saison
qui garantit le Bonbon XL à l'échange.

## Interface

- `pokemon` (facultatif) : nom français, anglais ou numéro, comme `pvp`, avec la même
  tolérance aux fautes (le nom lu est annoncé avant les tableaux) ; un nom qui désigne
  plusieurs formes les liste et sort en échec.
- `ivs` (facultatif, après `pokemon`) : les IV et le PC affiché en jeu après « @ »,
  comme `pvp` (`1/15/14@1478`, « x » pour un IV à déduire). Le PC est obligatoire : c'est
  lui qui donne le niveau ; des IV sans PC sortent en erreur (code 2), comme un PC
  qu'aucun niveau ne donne ou qui laisse plusieurs spreads.
- `--locale` : langue du nom de l'espèce ; par défaut celle du nom tapé.
- `--format=json` : `catch` (`rolls`, `guaranteed` — 0 sans espèce —, `megaBonus` :
  `megaLevel`, `percent`, et `levels` : `fromLevel`, `toLevel`, `percent` d'un tirage,
  `percentWithMega` dans l'ordre de `megaBonus`, `cp` avec une espèce), `transfer` (une
  entrée par tranche de niveau : `fromLevel`, `toLevel`, `percent`, et `cp` avec une
  espèce), `trade` (une entrée par distance : `fromKm`, `toKm` ou `null`, `percent`,
  `transferFromLevel` ou `null`, `forYours` — `trade`, `transfer` ou `either`, `null`
  sans IV —, et `cp` avec une espèce), `species` (`id`, `name`, `types`) avec une
  espèce, `yours` (`iv`, `cp`, `level`, `transferPercent`) avec des IV. Une chance
  s'écrit en pourcentage, de 0 à 100.
- Dans le texte, une chance se lit en pourcentage, avec une décimale au plus (2.5 %,
  12.5 %, 25 %, 100 %). Contrairement au « 1/x » de `pvp` et
  `inventory` (décision 138) : ces chances montent haut, et x y deviendrait décimal
  (1/3.2) — décision 142.
- Code de sortie 0 ; 1 pour une espèce introuvable ou ambiguë ; 2 pour des IV ou un PC
  refusés.

Trois sections :

- **Catch** : un seul tableau par niveau du Pokémon capturé : la chance d'un tirage sans
  Méga, puis avec une Méga de type partagé de chaque niveau qui en donne (2, 3, 4 ; le
  niveau 1 n'apporte rien et n'a pas de colonne), et avec une espèce la fourchette de PC
  de la tranche. Sous le tableau : le nombre de tirages ; avec une espèce, ses XL garantis
  et le total possible, et les types de Méga qui l'aident ; sans espèce, qu'une espèce
  évoluée, légendaire ou fabuleuse en garantit de 1 à 3.
- **Transfer** : niveau, chance d'un Bonbon XL, et avec une espèce la fourchette de PC
  de la tranche (du 0/0/0 à son premier niveau au 15/15/15 à son dernier).
- **Trade** : distance, chance, à partir de quel niveau le transfert paie mieux, et avec
  une espèce les PC de bascule : « trade ≤ x · transfer ≥ y ». Sous le tableau, une note
  dit que sous 100 km chaque dresseur tire sa propre chance. Avec des IV et un PC, une colonne « Yours (level N) » dit pour
  chaque distance s'il vaut mieux échanger ou transférer ce Pokémon, sa tranche est
  en gras dans Transfer, et la lecture du PC est annoncée avant les tableaux
  (« CP 1478 checks out for 1/15/14 (level 19) »).

## Règles

- **Capture** : trois tirages par capture, chacun réussi à la chance du niveau du
  Pokémon : 1 à 14,5 → 1/100 ; 15 à 19,5 → 1/20 ; 20 à 22,5 → 1/10 ; 23 à 25,5 → 3/20 ;
  26 à 30,5 → 1/5 ; 31 à 35 → 3/10. S'y ajoutent les Bonbons XL que l'espèce garantit à
  chaque capture : 0, 1, 2 ou 3 (en général forme de base, 1re évolution, 2e évolution,
  légendaire ou fabuleux, mais Pikachu 0, Raichu 1, Arceus 3). Une capture donne donc de
  la garantie à la garantie + 3.
- **Méga active** d'un type que partage le Pokémon capturé : elle ajoute à la chance de
  chaque tirage 0 au niveau 1, 10 % au niveau 2, 25 % au niveau 3, 30 % au niveau 4 (une
  chance plafonnée à 1). Une Méga à deux types aide les deux.
- **Transfert** par niveau du Pokémon : 1 à 14,5 → 1/40 ; 15 à 19,5 → 1/8 ; 20 à 22,5 →
  1/4 ; 23 à 25,5 → 3/8 ; 26 à 30,5 → 1/2 ; 31 et plus, jusqu'à 51 → 3/4. Les mesures
  s'arrêtent à 35, le plus haut niveau sauvage ; un Pokémon monté au-delà est pris dans la
  dernière tranche, extrapolation non vérifiée en jeu (choix de l'utilisateur).
- **Échange** par distance entre les lieux de capture, les mêmes tranches que les bonbons
  normaux (1, 2 ou 3) : moins de 10 km → 1/10 ; 10 à 100 km → 1/4 ; 100 km et plus →
  garanti. Ni le niveau du Pokémon ni un échange spécial ne changent la chance, ni la
  distance à l'intérieur d'une tranche. Sous 100 km, chaque dresseur tire pour lui.
- **Bascule** : le transfert paie mieux dès la première tranche dont la chance dépasse
  strictement celle de l'échange. Moins de 10 km → niveau 15 ; 10 à 100 km →
  niveau 23 ; 100 km et plus → jamais, l'échange gagne toujours.
- **Pokémon en main** : son niveau vient des IV et du PC (`IvDeducer`, jusqu'au niveau
  51) ; de deux niveaux qui donnent le même PC, le plus bas. À chaque distance, la
  meilleure chance l'emporte : l'échange, le transfert à ce niveau, ou l'un ou l'autre à
  égalité.
- **PC de bascule** pour un niveau de bascule L : un PC inférieur au PC du 0/0/0 au niveau
  L est forcément sous L (échanger) ; un PC supérieur au PC du 15/15/15 au niveau L − 0,5
  est forcément à L ou plus (transférer). Entre les deux, le niveau dépend des IV : la
  sortie texte le dit sous le tableau. Si aucun PC n'est sûrement sous L (plancher de 10),
  « trade ≤ » vaut `—` et `null` en JSON.
- Le PC suit la formule du jeu (`CpCalculator`) ; une forme Obscure a les mêmes stats que
  sa forme normale, la réponse est la même.

## Provenance

**Données communautaires, aucun fichier du jeu.** Échange : The Silph Road, « A Guide to
Candy XL Part 4: Trading » (près de 10 000 échanges ; 9,8 % sous 10 km, intervalle 9,0 à
10,7 % ; 25,0 % de 10 à 99,9 km ; 100 % au-delà), lu par l'archive web
(`web.archive.org/web/20220127235813/https://thesilphroad.com/science/guide-candy-xl-part-4-trading`).
Une première version tenait « 1~10 % » sous 10 km de PokéRanks, une reprise erronée de
cette étude ; l'utilisateur l'a relevé. Transfert : la même étude reprise par PokéRanks
(« How to maximize Candy XL drop rates », mars 2024), tranches « 1-14, 15-19… 31-35 »
lues ici comme des niveaux entiers et leurs demi-niveaux, la dernière prolongée jusqu'à
51 (voir Règles). Les valeurs vivent dans
`TransferCandyXl` et `TradeCandyXl`.

**Bonbons XL garantis et bonus Méga : le jeu**, game master de PokeMiners, au build.
`pokemonSettings.encounter.bonusXlCandyCaptureReward` par espèce, une seule valeur par
numéro de Pokédex quelle que soit la forme (`data/catch-candy.json`) ;
`megaEvoLevelSettings.effects.sameTypeExtraCatchCandyXlChance` par niveau de Méga
(`data/mega-levels.json`, `extraCandyXlChance`). Le jeu nomme ce bonus une chance de XL
en plus ; qu'il s'ajoute à chaque tirage est la lecture de Pokémon GO Hub (« +10 % to each
XL drop chance »), non vérifiée en jeu.

**Chance d'un tirage par niveau : Bulbapedia** (« Candy (GO) »), citée via les résultats
de recherche, la page refusant la lecture directe. Sa table répète la ligne « 15–19 » ; la
seconde, à 0,1, est lue comme la tranche 20–22, alignée sur les tranches du transfert.
Dans `CatchCandyXl`.

Non affichés : les **raids** et le **Super Bonbon XL**. Seul un dresseur de niveau 31 ou
plus reçoit des Bonbons XL, d'après les guides, et le game master
(`xlCandyMinPlayerLevel` : 31, pour monter un Pokémon au-delà de 40).

## Tests attendus

- Les tranches de transfert et leurs chances, de 1/40 à 3/4.
- La bascule : 15 sous 10 km, 23 de 10 à 100 km, jamais à 100 km et plus.
- Les PC d'une espèce : fourchette d'une tranche, PC de bascule, `—` quand le plancher de
  10 couvre le PC du 0/0/0.
- La capture : chance d'un tirage par tranche, bonus Méga ajouté à chaque tirage et
  plafonné à la certitude, bonus lus du tableau des niveaux de Méga.
- L'affichage en pourcentage : une décimale au plus, 100 % pour une chance sûre.
- Le Pokémon en main : niveau lu du PC, échanger ou transférer par distance, un niveau 50
  transféré à 3/4 ; IV sans PC et PC impossible refusés.
- La commande : sans espèce, avec une espèce (garantie et total, types de Méga), une
  espèce introuvable, le JSON.
