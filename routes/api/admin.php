<?php

use App\Http\Controllers\Admin\GeneralViewController;
use App\Http\Controllers\Admin\DashboardController;

// Admin AJAX routes moved to routes/web.php so web session/cookie encryption
// middleware executes in the proper order without being reordered by the api group.
