---
title: "Quanto produce un fotovoltaico da 50 kWp su un capannone?"
description: "Un esempio per una PMI a Bergamo, dalla produzione stimata a autoconsumo, energia immessa e risparmio in bolletta."
published: 2026-12-08
author: Redazione Fotovoltaico Pro
draft: false
---

<img src="/foto/impianto-industriale.webp" width="720" height="450" alt="Vista aerea di coperture industriali con moduli fotovoltaici" decoding="async">

A Bergamo, un impianto da **50 kWp** sul capannone dell’esempio produce circa **63.278 kWh all’anno**, secondo PVGIS. I kWp indicano la potenza nominale dei moduli. I kWh misurano l’energia prodotta in un periodo.

## Ipotesi del capannone

| Parametro | Valore utilizzato |
| --- | --- |
| Località | Bergamo, 45,6983° N e 9,6773° E |
| Superficie utile ipotizzata | 250 m², usando il criterio preliminare di 5 m²/kWp |
| Moduli e montaggio | Silicio cristallino, montaggio integrato nell’edificio |
| Orientamento e inclinazione | Sud, 20° |
| Perdite di sistema inserite | 14% |
| Ombre | Orizzonte del terreno incluso nel modello. Ostacoli locali esclusi dall’esempio |
| Fonte | PVGIS 5.3, PVGIS-SARAH3, serie 2005–2023. Calcolo dell’8 dicembre 2026 |

Il [calcolo PVGIS con gli input dell’esempio](https://re.jrc.ec.europa.eu/api/v5_3/PVcalc?lat=45.6983&lon=9.6773&peakpower=50&loss=14&angle=20&aspect=0&mountingplace=building&raddatabase=PVGIS-SARAH3&outputformat=json) restituisce 63.277,7 kWh annui medi. La superficie è un’ipotesi commerciale. La disposizione dei moduli e gli ingombri richiedono un rilievo della copertura.

## Due profili aziendali, stesso impianto

Entrambe le imprese fittizie consumano 90.000 kWh annui e operano senza batteria. Per mostrare l’effetto dell’orario di lavoro, ipotizziamo che l’impresa prevalentemente diurna usi il 60% della produzione e che quella con più carico fuori dalle ore solari ne usi il 30%. Sono quote illustrative, da sostituire con una stima ricavata dai consumi orari quando disponibili.

| Bilancio annuo | Attività prevalentemente diurna | Più carico fuori dalle ore solari |
| --- | ---: | ---: |
| Consumo | 90.000 kWh | 90.000 kWh |
| Produzione | 63.278 kWh | 63.278 kWh |
| Autoconsumo | 37.967 kWh | 18.983 kWh |
| Quota della produzione autoconsumata | 60% | 30% |
| Energia immessa | 25.311 kWh | 44.295 kWh |
| Prelievo residuo | 52.033 kWh | 71.017 kWh |

L’autoconsumo è la produzione moltiplicata per la quota ipotizzata, arrotondata al kWh. L’immissione è la produzione meno l’autoconsumo. Il prelievo residuo è il consumo meno l’autoconsumo.

## Quanto cambia la bolletta

Con un **costo evitabile ipotetico di 0,20 €/kWh**, scelto per l’esempio, il risparmio annuo da autoconsumo è **7.593,40 €** per l’impresa diurna e **3.796,60 €** per l’altra. Il calcolo moltiplica i kWh autoconsumati per il costo evitabile. Per stimare il tuo caso, ricava dalla bolletta la componente di costo che diminuisce quando prelevi meno energia. I ricavi da immissione si valutano a parte, usando le condizioni applicabili.

Raccogli una bolletta con consumi per fascia, i giorni e gli orari di attività e i metri quadrati utili. Puoi usarli nel [simulatore fotovoltaico per aziende](/configuratore/) e approfondire con le guide su [dimensionamento](/blog/scegliere-impianto/), [autoconsumo](/blog/risparmio-e-autoconsumo/) e [analisi economica](/blog/analisi-economica/).
