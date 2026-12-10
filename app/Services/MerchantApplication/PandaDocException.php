<?php

namespace App\Services\MerchantApplication;

/**
 * PandaDoc could not be reached or refused a call. It extends GhlException so the application
 * flow treats both the same way (saved as the agreement error, "Try again" on Step 2).
 */
class PandaDocException extends GhlException {}
