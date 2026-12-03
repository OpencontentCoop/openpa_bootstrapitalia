<?php /* #?ini charset="utf-8"?

# Caricamento massivo da file per i redattori (occsvimport, import sicuro): classi abilitate.
# Una classe si abilita solo con ENTRAMBI i valori: EnabledClasses[] e ImportKey[<classe>]
# (colonne che identificano una riga gia' presente nella pagina). Il permesso csvimport/safe_import
# e' dato dal ruolo che installa la classe (vedi installer, trasparenza-additional-anac-schemes).
[SafeImport]
# art.35 Tipologie di procedimento (cms#487)
EnabledClasses[]=administrative_procedure
ImportKey[administrative_procedure]=title

*/ ?>
