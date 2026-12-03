# Classement PvP — `app:pvp:rank`

## Interface

```bash
app:pvp:rank ectoplasma          # nom FR
app:pvp:rank gengar              # nom EN
app:pvp:rank 94                  # n° de dex
app:pvp:rank ectoplasma 1/15/14  # avec IVs atk/def/sta
app:pvp:rank ectoplasma 1/x/14@1478  # PC après @, IV inconnu déduit
app:pvp:rank marill 0/15/15 5/15/14 15/15/15  # plusieurs spreads côte à côte
app:pvp:rank marill 0/15/15@187 5/15/14@410   # chacun vérifié par son PC
```

Options : `--league` (répétable : `great`, `ultra`, `master`, `mega-great`,
`mega-ultra`, `mega-master`), `--shadow`, `--mega1` à `--mega4`,
`--floor` (voir « Plancher d'IV »), `--best-buddy`
(niveau 51), `--format=text|json`, `--locale=fr|en`.

**Le PC contrôle les IVs, et complète ceux qu'on ignore.** Le PC lu dans le jeu suit les
IVs après `@` (`1/x/14@1478`, décision 131), précédé ou non de `cp` comme en jeu
(`1/x/14@cp1478`, `@CP1478`, décision 132) : il appartient à un Pokémon, donc à son
spread, et la même notation sert partout où l'on tape des IVs (`inventory:add`). Un `x` à la place d'un IV le laisse déduire (seul `x` est accepté : `?` et `*` sont des
jokers du shell et devraient être entre guillemets). Le niveau est
inconnu : `IvDeducer` essaie chaque niveau jusqu'au plafond pour chaque spread qui suit le
motif, soit au plus 4096 × 101 calculs (0,13 s). Trois issues :
aucun spread ne donne ce PC → erreur, code 2 ; plusieurs le donnent → erreur, code 2, et
liste des candidats avec leur niveau (dix au plus) ; un seul → classement normal, précédé
de `Deduced 1/15/14 from CP 1478 (level 19).` (ou `CP 1478 checks out for …` quand les
trois IVs étaient tapés) et de la clé `deduction` en JSON. Un joker sans PC, un `@` sans
IVs devant (`@1478`) ou sans nombre d'au moins 10 derrière, est refusé (code 2).

**Le PC donne aussi le niveau, et ce qui est déjà trop monté se grise** (décision 129).
Évoluer et méga-évoluer gardent le niveau : une ligue dont la forme doit s'arrêter sous ce
niveau est hors d'atteinte. Le niveau où s'arrêter est celui de la colonne « <forme en
main> CP » pour une évolution (pour une méga, celui de la forme dont elle évolue), celui du
spread pour la forme en main ; un niveau égal garde la ligue. Quand le PC tombe sur plusieurs niveaux,
le plus bas compte : une ligue n'est hors d'atteinte que si le Pokémon l'a sûrement
dépassée.

La ligue reste dans le tableau, en une ligne grise : le rang d'espèce sans moveset, de
quoi voir si le Pokémon aurait mieux valu dans une ligue inférieure. IVs et PC où
s'arrêter n'y montrent qu'un tiret : plus rien ne s'y joue. Une forme dont toutes les ligues sont hors d'atteinte
garde son tableau, tout en gris.

```
 CP 1025 checks out for 3/14/14 (level 50).
  Great League   #82 / 1154  (score 87.7)   —   —
```

En JSON, chaque ligue porte `poweredUpTooFar` (`false` sans PC).

Un nom saisi dans **l'une ou l'autre langue** résout : l'index de recherche contient les
noms de toutes les locales embarquées, indépendamment de la langue d'affichage. Les
formes aussi : « Raichu (d'Alola) » et « Raichu (Alolan) » désignent la même espèce.

**La langue de la réponse est celle de la question.** Sans `--locale`, demander
« Ectoplasma » répond en français, « Gengar » ou « 94 » en anglais — qui est le défaut,
car c'est la langue du méta et des noms d'attaques. 165 des 1025 espèces s'écrivent
pareil dans les deux langues (Pikachu, les Nidoran…) : deviner y serait un pile ou face,
donc le défaut s'applique et `--locale=fr` reste là pour trancher.

Le coût de cette détection est nul : deux lectures dans un catalogue déjà chargé
(0,26 s avec ou sans, mesuré). C'est pourquoi elle est préférée à un drapeau `--fr`, qui
ferait doublon avec `--locale` tout en obligeant à le taper à chaque fois.

Sortie d'erreur : identifiant inconnu → code 1 ; identifiant ambigu → liste des formes
candidates et code 1 ; IVs invalides → code 2 (`Command::INVALID`).

La résolution de l'identifiant est **insensible à la casse et aux accents**
(`ectoplasma` = `Ectoplasma`). Un nom ambigu liste les candidats au lieu de deviner.

**Une faute de frappe est corrigée, et la réponse le dit.** Quand ni le nom exact ni un
début de nom ne trouvent rien, on prend le nom le plus proche par distance de Levenshtein
(`levenshtein()` natif, `TypoTolerance`) : « flozizarre » donne Florizarre, avec
`Interpreted "flozizarre" as Florizarre.` avant les tableaux et `guessedFrom` en JSON.
La tolérance croît avec la longueur — 0 faute jusqu'à 3 lettres, 1 jusqu'à 5, 2 jusqu'à
9, 3 au-delà — et un numéro de Pokédex n'est jamais corrigé. Les noms entiers passent
avant les débuts de nom (« Giratima » atteint les deux Giratina par leur début) ; deux
noms à égalité sont listés comme un nom ambigu. La langue de la réponse suit le nom le
plus proche : « flozizarre » répond en français.

**Tab complète le nom dans le shell.** Une fois `pogo completion zsh` chargé (bash et fish
aussi), `pogo pvp melo<Tab>` propose les noms qui commencent par ce qui est tapé, dans les
deux langues, toutes formes comprises : `melodelfe` décrit « Mélodelfe »,
`raichudalola` « Raichu (d'Alola) ». Le mot inséré est le nom replié (`NameNormalizer`),
pas le nom affiché : le shell ne garde que ce qui commence par les lettres tapées, donc
« melo » n'atteindrait jamais « Mélodelfe », et un nom avec espace ou apostrophe
exigerait des guillemets. Le nom replié se résout comme le nom entier, et la réponse
parle sa langue. Rien n'est proposé sans au moins une lettre. La complétion ne remplace
pas la correction des fautes : elle aide pendant la frappe, la correction rattrape ce qui
est tapé sans Tab (commande collée, script, faute déjà faite). Les deux se complètent
(décision 114). Coût : un démarrage du conteneur `prod` par Tab, ~0,3 s.

**Méga et obscur ne se demandent pas par leur nom.** « Ectoplasma (Méga) » et « Gengar
(Shadow) » ne résolvent rien. La méga s'affiche d'elle-même, comme évolution de la forme
tapée (« Évolutions ») ; l'obscur se demande avec `--shadow`. Offrir les deux voies ferait deux
orthographes à connaître par langue pour le même résultat.

Les formes **sans drapeau** gardent leur nom comme seule voie d'accès : régionales
(`Raichu (d'Alola)`), Origine/Alternative, Totémique… Elles se combinent aux drapeaux :
`"Giratina (Alternative)" --shadow` donne bien la forme alternative obscure.

## Mégas et Mega Editions

Depuis la saison *Twilight Trails* (8 septembre 2026), les méga-évolutions sont admises
en combat de ligue, mais **uniquement dans les Mega Editions** — elles restent interdites
dans les ligues standard. Une Mega Edition admet une méga par équipe, le reste de
l'équipe étant des Pokémon ordinaires, classés eux aussi. Par défaut chaque forme reçoit
donc ses trois ligues : Mega Editions pour une méga, ligues standard sinon. Avec
`--league`, une méga n'est classée que dans les Mega Editions demandées — la classer en
Great League ne répondrait jamais que « non classé » — et les autres formes dans toutes
les ligues demandées.

**Seize mégas portent le tag `supermega`** : une attaque chargée supplémentaire,
exclusive, suffixée `_PLUS` dans les données et marquée `isMegaMove`. Le moveset les
affiche naturellement à trois attaques chargées, et une note le signale.

**Une méga se réduit d'elle-même au plafond, une fois méga-évoluée** (décision 130).
Depuis le changement de Scopely, une méga ou une primo-résurgence dont le PC dépasse le
plafond d'une Mega Edition est ramenée, le temps du combat, au plus haut niveau qui tient
sous le plafond ; ses IVs ne bougent pas, et elle retrouve son niveau après. Mais elle
s'inscrit sous sa forme normale : un Dracolosse ≤ 1500 entre en Mega Great, méga-évolue en
combat et passe à 1500. Le PC où s'arrêter est donc **le même qu'en ligue classique**,
celui de la forme dont la méga évolue (`EvolutionPath::registering()`) : Dratini 375 CP
pour Dracolosse comme pour Méga-Dracolosse, Altaria 1476 CP pour Altaria comme pour
Méga-Altaria. Le grisé du PC et le refus d'`inventory:add` avec un PC suivent la même
forme. Le rang d'IV de la méga est inchangé : le jeu la ramène au niveau que notre calcul
choisit, toujours sous celui de sa forme normale puisque ses stats sont plus hautes.

**Le niveau de méga ne touche plus le PC.** `--mega1` à `--mega4` choisissent le niveau
auquel les mégas de la famille sont classées, 3 par défaut (le niveau qu'on vise en PvP).
D'après le game master, relevé sur les 139 templates `MEGA_EVOLUTION_LEVEL_*` :

| | niv. 1 | niv. 2 | niv. 3 | niv. 4 |
|---|---|---|---|---|
| `selfCpBoostAdditionalLevel` | absent | absent | absent | **2** |
| `sameTypeAttackBoost` | 1,3 | 1,3 | 1,3 | 1,3 |
| Rechargement | 7 j | 5 j | 3 j | 1 j |
| Bonbons | 1 | 1 | 2 | 3 |

Le `selfCpBoostAdditionalLevel` du niveau 4 n'atteint aucun combat : la réduction au
plafond l'efface en Mega Great et Ultra, et le jeu l'écarte en Master League. Le gain de
PC en méga-évoluant (« +64 % ») n'est plus affiché non plus : il ne décrit plus le PC du
combat. Il n'est plus
lu au build. Le `sameTypeAttackBoost` ne varie à aucun niveau et s'applique aux
**coéquipiers en raid**, pas à la méga. La note de pied ne donne plus que le temps de
recharge (« Mega level 3: 3-day cooldown. »).

**En revanche le niveau multiplie la puissance de base de l'attaque exclusive** —
×1,0 / ×1,1 / ×1,2 / ×1,3 du niveau 1 au niveau 4. C'est la seule progression qui se voie
en combat. Le pied de tableau l'affiche en **valeur de base + bonus** (« Rafale Psy+,
puissance 60 + 12 ») plutôt qu'en multiplicateur : on lit le gain sans faire la
multiplication de tête.

L'attaque est reconnue par le drapeau `isMegaMove` du jeu, pas par le « + » de son nom.
Sa puissance et son coût en énergie vivent dans `data/moves.json`, généré au build — la
même donnée servira à comparer le DPE d'une `_PLUS` à sa version de base.

⚠️ **Cette valeur est la seule du projet qu'aucun fichier amont ne confirme.** La liste
exhaustive des clés de `MEGA_EVOLUTION_LEVEL_*` n'en contient aucune trace ; elle vient
de [pokemongo.fandom.com](https://pokemongo.fandom.com/wiki/Mega_Evolution#Additional_Charged_Attacks),
qui cite une analyse Silph Road. Elle est donc écrite en constante documentée dans
`MegaLevelTableBuilder`, pas déduite des données — à revérifier si le méta bouge.

**Une méga n'a pas d'option : elle suit la forme tapée.** `altaria` affiche Altaria puis
Méga-Altaria ; `dracaufeu` affiche ses deux mégas X et Y, sans rien à départager. Seule la
forme de base méga-évolue : une forme régionale qui partage le n° de dex d'une méga
(Flagadoss de Galar) ne l'atteint pas, et un obscur doit d'abord être purifié — ce qui
retire les IVs classés.

**Une ligue sans plafond n'affiche ni CP de montée ni niveau.** Sans cap, il n'y a aucun
CP à viser, et tous les spreads atteignent le niveau plafond : le répéter à chaque ligne
ne dirait rien. En Master on lit donc « CP 3576 » et un tiret dans la colonne de montée.

## Évolutions

On connaît souvent la forme qu'on a en main, pas celle qui combattra. **La commande classe
donc la forme tapée et tout ce qu'elle peut devenir**, en profondeur d'abord, chaque forme
suivie de sa méga : `ralts` donne Gallame, Méga-Gallame, Gardevoir, Méga-Gardevoir —
un tableau par forme, titré de son seul nom et de son n° de dex (« Gallame — #475 ») :
la forme en main est déjà nommée par la colonne de montée. Le titre d'une méga précise le
niveau de méga auquel elle est classée (« Malamar (Méga, level 3) — #687 »), puisque ce
niveau renforce son attaque exclusive. Une forme finale n'affiche que sa méga, s'il y en a
une.

**Une forme qui évolue encore et qu'aucune ligue ne classe est masquée**, la forme tapée
comprise : Tarsal et Kirlia ne rempliraient qu'un tableau de « unranked », et la colonne
de montée des tableaux suivants répond déjà pour la forme en main. Celles qu'une ligue
classe restent (Bulbizarre, Herbizarre, Galifeu en Great). Les formes finales restent
toujours, y compris « non classé » : elles sont la réponse, et une forme finale tapée ne
laisserait rien à afficher. Une méga ne compte pas comme évolution suivante : Gardevoir
est finale. Le test ne lit que le
classement (une recherche en mémoire), donc une forme masquée ne coûte pas ses 4096
spreads.

**Évoluer garde les IVs et le niveau.** Le CP à atteindre avant d'évoluer est donc celui
de la forme en main, au niveau où l'évolution est classée — pour une méga, au niveau où
plafonne la forme dont elle évolue, qui est celle qui s'inscrit. Il occupe la colonne de
montée, **nommée d'après la forme tapée** (« Ralts CP », en anglais comme le reste de
l'interface, le nom suivant `--locale`) : c'est le nombre qu'on lit à l'écran pendant
la montée. Une seule colonne pour les évolutions et les mégas, puisque c'est la même
question. La note de pied le rappelle une fois pour toute la famille.

**L'arbre vient des liens « vers l'avant » de pvpoke** (`family.evolutions`), seuls
conservés au build : les liens arrière (`parent`) les contredisent à une douzaine
d'endroits (Rattatac a pour parent le Rattata d'Alola alors que le Rattata ordinaire le
liste). Un lien vers une forme absente du catalogue est ignoré.

**Un obscur évolue en obscur, et n'a pas de méga.** pvpoke omet les liens de certains
obscurs (Évoli) : un obscur suit ceux de sa forme ordinaire. Une évolution sans entrée
obscure est écartée plutôt que remplacée par la forme ordinaire, qui répondrait pour un
Pokémon que l'obscur ne peut pas devenir.

Coût : chaque forme affichée classe les 4096 spreads dans chaque ligue. Mesuré à 1,7 s
pour la famille de Tarsal (4 formes affichées) et 2,5 s pour Évoli (9 formes).

## Sans IVs — rang d'espèce

Position de l'espèce dans le classement de chaque ligue, telle que publiée par pvpoke :
Great (cap 1500), Ultra (2500), Master (10000). On affiche le rang, le score et le
**moveset recommandé** (clé `moveset` du classement : l'attaque rapide, puis les
chargées).

Une attaque figurant dans les `eliteMoves` de l'espèce est marquée `*` : elle coûte un
TM Élite, ce qu'il vaut mieux savoir avant de viser le moveset. Une légende n'apparaît
que si au moins une attaque affichée l'est.

## Avec IVs — rang interne à l'espèce

Calcul local, sans réseau :

1. Pour chacune des **4096** combinaisons d'IV (atk, def, sta ∈ [0,15]) :
   - trouver le **niveau maximal** (pas de 0,5 ; plafond 50, ou 51 en best buddy)
     tel que `CP ≤ cap` de la ligue ;
   - `CP = max(10, floor( (base_atk+iva) × (base_def+ivd)^0.5 × (base_sta+ivs)^0.5 × CPM² / 10 ))` ;
   - `statProduct = (base_atk+iva)×CPM × (base_def+ivd)×CPM × floor((base_sta+ivs)×CPM)`.
2. Trier par `statProduct` décroissant, **puis par total d'IVs décroissant**. Les
   égalités parfaites sont fréquentes (au plafond, 15/15/15 et 15/15/14 plafonnent aux
   mêmes PV, donc au même stat product au bit près) : les spreads sont alors
   interchangeables en jeu, et c'est celui que le joueur reconnaît qui l'emporte.
3. Sortie par ligue : le **rang** des IVs demandés (sans « % du rang 1 », décision 138), CP et niveau,
   **et le meilleur spread de la ligue** — celui qu'il faut chercher. Ce dernier est
   calculé même sans IVs fournis, et masqué en sortie texte quand les IVs demandés sont
   déjà le rang 1, puisque la ligne ne ferait que se répéter. En `--format=json` il est
   toujours présent : un consommateur machine ne veut pas d'un champ conditionnel.

En Master League le meilleur est 15/15/15 : la donnée dit d'elle-même qu'une ligue sans
plafond ne récompense pas la recherche de spreads, sans avoir à l'expliquer en prose.

Les demi-niveaux ne sont pas dans la table PokeMiners : ils s'interpolent par
`CPM(L+0.5) = sqrt( (CPM(L)² + CPM(L+1)²) / 2 )`.

## Plancher d'IV

L'origine du Pokémon fixe l'IV minimum de chacune des trois stats. `--floor` le prend
comme un entier, ou par un alias de source : `wild` 0, `good` 1, `great` 2, `ultra` 3,
`weather` 4, `best` 5, `shadow` et `giovanni` 6, `raid`, `egg` et
`research` 10, `lucky` 12. Défaut : `wild`, qui ne change rien au classement.

- Le classement des 4096 n'est **pas** refait : le meilleur spread possible
  (`IvRanking::bestFrom`) garde son rang absolu, puisque c'est ce que le plancher coûte
  (« le mieux qu'un échange Best Friend puisse donner est #180 / 4096 »).
- Les IVs donnés gardent aussi leur rang absolu, et gagnent leur rang parmi les spreads
  que le plancher laisse possibles (`TradeOdds::position`, « #4 / 1331 »). Le texte ne l'affiche
  que sous un plancher non nul ; le JSON l'a toujours (`ivRankWithinFloor`, `ivFloor`),
  à `null` pour des IVs sous le plancher. Le JSON dit aussi combien de ces spreads les
  battent (`beatenWithinFloor`, sur `spreadsWithinFloor`), égalités de stat product
  exclues comme dans `app:inventory:list` sous un plancher : zéro, plus la peine d'échanger, même pour une
  capture sauvage sous le plancher.
- **Le plancher 0 reste en vue.** Sous un plancher non nul, une ligne
  `0/15/15  best overall — CP …` suit celle du meilleur spread au-dessus du plancher :
  ce qu'une capture sauvage pourrait donner, pour juger si l'échange vaut la peine. Elle
  disparaît quand le plancher garde ce spread (15/15/15 en Master League). Le JSON l'a
  toujours (`bestIvWithoutFloor`, égal à `bestIv` sans plancher).
- **Des IVs sous le plancher sont classés quand même**, sans rang dans le plancher. Le
  plancher dit ce qu'on peut chasser, pas d'où vient le Pokémon en main : réglé une fois
  pour les échanges (`pvp.floor`), il ne doit pas obliger à taper `--floor=wild` pour une
  capture sauvage. Pour la même raison, la déduction par le PC ne filtre pas par plancher.
- Si aucun spread au-dessus du plancher ne tient sous le cap de CP, la ligue est
  `ineligible`, comme pour une espèce trop forte ; le texte dit alors « nothing above
  floor N fits under the cap » et garde le meilleur spread sans plancher.

Sources des valeurs : Bulbapedia et GamePress pour les échanges (Good 1, Great 2, Ultra 3,
Best 5, chanceux 12). `shadow` vise le raid obscur et Giovanni (6, dittobase et Pokémon
GO Hub), pas les sbires dont le plancher est incertain : ceux-là passent par un nombre.
Pas d'alias `purified`, à la demande de l'utilisateur.

## Plusieurs IVs

Plusieurs spreads donnés à la suite sont **pesés côte à côte** dans la même commande
(décision 126) : une ligne par spread, dans l'ordre tapé, une colonne par ligue. Les
tableaux par forme ne servent qu'à un spread : répétés pour chacun, ils ne se
compareraient pas.

```
 Marill — floor best (5)
 ---------- ------------------ ------------------ ...
  IVs        Great League       Ultra League
             Azumarill #28           Azumarill #823
 ---------- ----------------------- ---------------------- ...
  0/15/15    ★ #1                      #1654
  5/15/14      #341 · #4 / 1331        #698 · #601 / 1331
  15/15/15     #2550 · #797 / 1331   ★ #1 · #1 / 1331
```

Avec un PC par spread :

```
  IVs                      Great League       Ultra League
                           Azumarill #29      Azumarill #821
  0/15/15  CP 187 lvl 20   ★ #1                 #1654
  5/15/14  CP 410 lvl 48   powered up past      #698 · #601 / 1331
  1/14/14@500              No level gives CP 500 with IVs 1/14/14; check the IVs and the CP.
```

- **Chaque ligue répond par la forme qu'elle classe le mieux** (rang d'espèce de pvpoke,
  `BestForms`), comme l'inventaire (décisions 94 et 127) : Spectrum plutôt qu'Ectoplasma
  en Super si Spectrum y est mieux classé. La colonne nomme la forme et son rang d'espèce,
  qui dit pourquoi elle l'est. Une ligue qu'aucune forme ne classe répond par la dernière
  forme affichée, une forme finale.
- Une cellule donne le rang des IVs, sans « / 4096 » (toute espèce en a 4096), et sous un
  plancher non nul leur rang parmi les spreads qu'il laisse (« #4 / 1331 »), absent pour
  des IVs sous le plancher. Pas de « % du rang 1 » (décision 138). ★ marque le meilleur des spreads donnés dans la ligue ; sous un plancher non
  nul, une cellule verte dit qu'aucun échange ne la bat (`TradeOdds`, égalités exclues).
- Pas de moveset, de CP où s'arrêter, ni de forme intermédiaire : un spread seul les
  donne. Les notes se réduisent à ce qui change les chiffres : un plafond de niveau autre
  que 50, le niveau de méga quand une méga est classée.
- **Chaque spread a son PC** (décision 131), facultatif. Il s'affiche à côté des IVs avec
  le niveau qu'il donne (`CP 187 lvl 20`, plusieurs niveaux séparés par `/`) : de quoi
  comparer au jeu et voir une erreur de saisie. Des IVs déduits portent une `*`, expliquée
  sous le tableau.
- **Une ligue que le PC a dépassée se grise** dans la cellule du spread (« powered up
  past »), même règle que pour un spread seul : le niveau déduit passe celui où la forme
  qui répond pour la ligue doit s'arrêter. La cellule ne concourt plus pour ★ ; les autres
  spreads de la colonne restent normaux. Une note l'explique quand une cellule est grise.
- **Un spread que son PC refuse garde sa ligne**, tapé tel quel (`1/14/14@500`), avec la
  raison sur toute la largeur, en rouge ; les autres spreads sont pesés quand même, et la
  commande sort en code 2 pour qu'un script le voie. Un PC qui laisse plusieurs spreads
  est refusé de même (« fits 4 spreads; give one more IV »), sans la liste des candidats,
  que donne un spread seul. Si tous sont refusés, seules les erreurs s'affichent.
- En `--format=json`, une liste de résultats, chacun tel qu'un spread seul le donne ;
  un spread refusé y devient `{iv, cp, refused, candidates}`. Tout
  résultat JSON porte `bestForms` : la forme qui répond pour chaque ligue, par id.
- Coût : le classement des 4096 spreads ne dépend ni des IVs ni du plancher ; il est
  calculé une fois par forme, ligue et plafond de niveau, et réutilisé
  (`IvRankingCache`). Plusieurs spreads coûtent à peu près autant qu'un seul.

## Déjà gardé — l'inventaire consulté

« Ce que je tiens là, ai-je déjà mieux en réserve ? Inutile de chasser ou d'échanger
pour une ligue où je garde déjà ce que le plancher peut donner de mieux. » (décision 134)

```
  Great League   #93 / 1157  (score 88.0)   1/15/14  #17 / 4096 — CP 1495 at level 34
                 Dragon Breath → …          1/15/15  best — CP 1499 at level 34
                                            1/15/15  inventory (Dratini), #1 — nothing beats it
```

- **Une seule règle, le plancher** : une entrée gardée est signalée quand **aucun spread
  au-dessus du plancher ne la bat** (`TradeOdds`, égalités de stat product exclues comme
  dans `app:inventory:list` sous un plancher). Au plancher 0, c'est le rang 1 ou un spread à égalité avec
  lui ; sous un plancher non nul, le meilleur du plancher ou mieux — une capture sauvage
  meilleure que tout échange comprise. Le plancher est celui du classement : `--floor`
  tapé ou `pvp.floor` réglé, c'est le même défaut d'option (décision 104).
- **Quelles entrées** : celles des ligues affichées, sur la lignée de la forme tapée — la
  même forme, une forme qui peut la devenir ou qu'elle peut devenir (`RelatedEntries`,
  comme `inventory:add -u`, décision 133). Une autre branche (Noctali pour Aquali) ou
  l'obscur d'une forme ordinaire ne comptent pas. Chacune se pèse comme la forme que sa
  ligue classe le mieux depuis la plus évoluée des deux, au plafond 50, comme
  l'inventaire, quels que soient `--best-buddy` et les IVs tapés : la question est ce que
  je garde, pas ce que je tiens.
- **Rien n'est dit sinon** : ni entrée gardée moins bonne, ni ligue sans entrée. Le
  tableau répond déjà au reste ; `app:inventory:list -u` dit ce qu'un échange peut encore
  améliorer.
- **Compte** : `-a, --account`, défaut `global.account` (décision 118), comme
  l'inventaire. Un inventaire illisible ne bloque pas le classement : un avertissement le
  dit, sur la sortie d'erreur.
- **Dans le tableau** : une ligne verte de plus dans la cellule IVs de la ligue, dans le
  tableau de la forme comme laquelle l'entrée est pesée, avec la forme gardée entre
  parenthèses quand elle diffère (« inventory (Dratini) »). Une entrée sans place —
  ligue grisée par le PC, inéligible, forme non affichée — garde une ligne après les
  notes (« Inventory — Great League: … »). Avec plusieurs spreads, une ligne `inventory`
  sous les spreads de la grille, une cellule par ligue (« Dratini 1/15/15 #1 », rang
  comme la forme pesée), expliquée par une note. En JSON, chaque résultat porte
  `alreadyKept` : une liste de `{league, id, species, iv, form, position}`, vide sans
  entrée.

## Tests attendus

- déjà gardé : rang 1 signalé au plancher 0, un spread à égalité aussi, un rang 2 non ;
  sous un plancher, le meilleur du plancher signalé, un moins bon non ; une forme en
  dessous gardée pesée comme la forme évoluée ; autre branche, obscur et autre ligue
  ignorés ; ligues limitées à celles affichées ;
- CP connus de référence (ex. : Ectoplasma 15/15/15 niv. 40) → valeurs exactes ;
- rang 1 en Great d'une espèce documentée (ex. : Azumarill 0/15/15-ish) ;
- résolution des trois formes d'identifiant vers la même espèce ;
- complétion : les noms dont la forme repliée commence par le texte tapé, quelle que soit
  la casse, toutes formes et les deux langues ; rien pour un texte vide ;
- les 4096 combos produisent 4096 rangs sans trou ni doublon de position ;
- plusieurs IVs : une ligne chacun dans l'ordre tapé, chaque ligue répondue par la forme
  qu'elle classe le mieux, ★ sur le meilleur de chaque ligue, vert sous un plancher pour
  un spread qu'aucun échange ne bat ;
- plusieurs IVs avec PC : chaque spread porte le sien, PC et niveau affichés, IVs déduits
  marqués, cellule grise hors du ★ pour une ligue dépassée, spread refusé gardé en ligne
  sans arrêter les autres ; un spread seul refusé l'est entièrement ;
- `@` sans IVs devant ou sans nombre derrière refusé ; `@cp1478` lu comme `@1478` ;
- un spread sauvage meilleur que tout échange n'est battu par aucun ;
- PC d'un spread seul : une ligue où la forme doit s'arrêter sous le niveau déduit se grise en une
  ligne (rang d'espèce seul, tirets ailleurs), une forme sans ligue restante garde son
  tableau, un niveau égal garde la ligue normale, une méga se grise avec la forme dont
  elle évolue ;
- une méga s'arrête au PC de la ligue classique, et son rang d'IV est le même à tout
  niveau de méga.
