# Zkouška na plných datech: hledání a výměra z hranic

Filtr, výběr a exporty byly dosud vyzkoušené jen na výřezu 160 parcel. Na všech 271 714 parcelách obstály: dlaždice, detail,
filtr i exporty odpovídají do 0,3 s a kontrola parcel podél hranic katastrálních území nenašla přehlédnuté sousedy. Ukázaly se dvě věci:

## 1. Hledání zatajovalo parcely

Číslo bez poddělení má najít všechna poddělení, seznam ale končil po 20 a nic o tom neřekl. Týká se to 1 699 čísel v okrese,
v k. ú. Nová Paka má číslo 3626 celkem 245 parcel.

Kritéria přijetí: seznam obsahuje všechny nalezené parcely a napíše jejich počet; kdyby jich bylo víc než limit, řekne to;
u každé je druh pozemku a výměra, aby se v dlouhém seznamu dalo vybírat.

## 2. Zapsaná výměra nesedí s hranicemi

U 24 010 parcel (9 %), vesměs do 3 000 m², se zapsaná výměra liší od plochy jejich hranic o víc než 5 % (a víc než 5 m²).
Nemusí to být chyba, ale kdo pozemek kupuje, má to vědět.

Kritéria přijetí: detail ukáže obě výměry a větší rozdíl pojmenuje; výběr totéž pro součet; CSV i GeoJSON mají sloupec navíc.
Plocha se počítá v S-JTSK, ne ve Web Mercatoru, který ji tady zvětšuje asi 2,5krát. Bez nového importu.
