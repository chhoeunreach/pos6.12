<?php

namespace Modules\LoanManagement\Http\Controllers\Concerns;

use Modules\LoanManagement\Http\Controllers\ApiResponseTrait;

/**
 * JSON envelope for the mobile API controllers: { success, message, data }.
 * Same helpers as ApiResponseTrait (ok / fail / money), under the name the Api controllers use.
 */
trait FormatsApiResponse
{
    use ApiResponseTrait;
}
