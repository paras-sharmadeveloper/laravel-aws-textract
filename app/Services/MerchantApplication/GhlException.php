<?php

namespace App\Services\MerchantApplication;

use RuntimeException;

/** GoHighLevel could not be reached or refused a call. The message is for logs, not for applicants. */
class GhlException extends RuntimeException {}
