<?php
/* Angaben fuer den Healthcheck (bin/healthcheck, gesund.php). */
return array(
    'name' => 'Pumpenwächter',
    'bibliothek' => 'html/pw_lib.php',
    'lage' => 'pw_gesund_lage',
    'takt' => array('cron.01min'),
    'konfig' => array('pumpenwacht.json' => '.backup.json'),
);
