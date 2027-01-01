<?php

namespace App\Services\Assistant;

use RuntimeException;

/** Le fournisseur n'a pas répondu (panne, quota, clé refusée, délai dépassé). */
class FournisseurIndisponible extends RuntimeException {}
