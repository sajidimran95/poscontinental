<?php

namespace App\Http\Resources\Rep;

use App\Models\Item;
use App\Support\SalesAppApi\Mappers;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Item */
class ItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return Mappers::item($this->resource, $request);
    }
}
