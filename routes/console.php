<?php

use Illuminate\Support\Facades\Schedule;

// R39 : ouverture et fermeture des scrutins à leur date-heure.
Schedule::command('scrutins:basculer')->everyMinute()->withoutOverlapping();

// Archives ZIP (coupons, documents de phase) : supprimées à l'expiration de leur délai de téléchargement.
Schedule::command('archives:purger')->everyFifteenMinutes()->withoutOverlapping();
