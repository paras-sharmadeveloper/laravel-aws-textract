<?php

namespace App\Services\AffiliatePortal\Pipedrive;

use RuntimeException;

/** Pipedrive answered 404: the record was deleted for good (or never existed). */
class PipedriveNotFound extends RuntimeException {}
