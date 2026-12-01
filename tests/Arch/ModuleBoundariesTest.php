<?php

declare(strict_types=1);

// Modules reach each other only through Core and the modules they require (ARCHITECTURE §3). Partners reads
// tables with Core's readers (S4.20), never with anything in Members.
arch('partners does not depend on members')->expect('Modules\Partners')->not->toUse('Modules\Members');
