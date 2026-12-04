<?php

namespace App\Http\Resources\Rep;

use App\Models\Customer;
use App\Support\SalesAppApi\Mappers;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Customer */
class CustomerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return Mappers::customer($this->resource);
    }
}
