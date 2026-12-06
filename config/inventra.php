<?php

return [
    // Cuentas que un Coordinador puede crear por mes calendario si no tiene un límite propio.
    'limite_altas_mensual' => (int) env('USUARIOS_LIMITE_MENSUAL', 5),
];
