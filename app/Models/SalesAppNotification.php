<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesAppNotification extends Model
{
    protected $fillable = ['company_id', 'user_id', 'type', 'title', 'body', 'important', 'data', 'read_at'];

    protected function casts(): array
    {
        return [
            'important' => 'boolean',
            'data' => 'array',
            'read_at' => 'datetime',
        ];
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'title' => $this->title,
            'body' => (string) $this->body,
            'important' => (bool) $this->important,
            'data' => $this->data ?: (object) [],
            'read' => $this->read_at !== null,
            'created_at' => optional($this->created_at)?->toIso8601String(),
        ];
    }
}
