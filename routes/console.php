<?php

use Illuminate\Support\Facades\Schedule;

// R39 : ouverture et fermeture des scrutins à leur date-heure.
Schedule::command('scrutins:basculer')->everyMinute()->withoutOverlapping();

// Archives ZIP des coupons : supprimées à l'expiration de leur délai de téléchargement.
Schedule::command('acces:purger-archives')->everyFifteenMinutes()->withoutOverlapping();
