<?php

/*
|--------------------------------------------------------------------------
| Sales App API contract (shared across projects)
|--------------------------------------------------------------------------
|
| The mobile Sales App always uses the API field names below.
| Each project only changes the "local" side of the maps — never rename
| site DB columns / POS UI fields to match the app.
|
| Example (other project):
|   'order_number' => 'pos_order'   // API still returns order_number
|
| This Continental project maps mostly 1:1; only a few differ
| (brand ← manufacturer, available_qty ← available_quantity).
|
*/

return [

    'enabled' => (bool) env('SALES_APP_API_ENABLED', true),

    'name' => 'sales-app',

    'version' => '1.2.0',

    'base_path' => '/api/rep',

    /*
    | API response/request key => local model attribute (this project).
    | Change only the right-hand side when wiring another schema.
    */
    'fields' => [

        'user' => [
            'id' => 'id',
            'name' => 'name',
            'email' => 'email',
            'username' => 'username',
            'company_id' => 'company_id',
            'site_id' => 'site_id',
        ],

        'customer' => [
            'id' => 'id',
            'customer_id' => 'customer_id',
            'company_name' => 'company_name',
            'contact' => 'contact',
            'telephone' => 'telephone',
            'mobile' => 'mobile',
            'email' => 'email',
            'address' => 'address',
            'city' => 'city',
            'state' => 'state',
            'zip_code' => 'zip_code',
            'country' => 'country',
            'is_inactive' => 'is_inactive',
            'price_level_id' => 'price_level_id',
            'balance' => 'balance',
            'credit_limit' => 'credit_limit',
            'messages_alerts' => 'messages_alerts',
            'payment_term_id' => 'payment_term_id',
            'sales_rep_id' => 'sales_rep_id',
            'last_order_on' => 'last_order_on',
            'customer_since' => 'customer_since',
        ],

        'item' => [
            'id' => 'id',
            'item_code' => 'item_code',
            'description' => 'description',
            'extended_description' => 'extended_description',
            'unit_of_measure' => 'unit_of_measure',
            'brand' => 'manufacturer',
            'list_price' => 'list_price',
            'available_qty' => 'available_quantity',
            'primary_upc' => 'primary_upc',
            'department_id' => 'department_id',
            'category_id' => 'category_id',
            'subcategory_id' => 'subcategory_id',
            'thumbnail_path' => 'thumbnail_path',
            'image_path' => 'image_path',
        ],

        'order' => [
            'id' => 'id',
            'order_number' => 'order_number',
            'order_type' => 'order_type',
            'status' => 'status',
            'priority' => 'priority',
            'order_date' => 'order_date',
            'required_date' => 'required_date',
            'customer_po_no' => 'customer_po_no',
            'reference_no' => 'reference_no',
            'comments' => 'comments',
            'customer_id' => 'customer_id',
            'sales_rep_id' => 'sales_rep_id',
            'subtotal' => 'subtotal',
            'trade_discount' => 'trade_discount',
            'freight' => 'freight',
            'tax' => 'tax',
            'total' => 'total',
            'created_at' => 'created_at',
            'updated_at' => 'updated_at',
        ],

        'order_line' => [
            'id' => 'id',
            'line_no' => 'line_no',
            'item_id' => 'item_id',
            'item_code' => 'item_code',
            'description' => 'description',
            'uom' => 'uom',
            'qty_ordered' => 'qty_ordered',
            'qty_shipped' => 'qty_shipped',
            'price' => 'price',
            'discount' => 'discount',
            'line_total' => 'line_total',
            'line_message' => 'line_message',
        ],
    ],

    /*
    | Inbound aliases the app may send → canonical API request keys.
    | Local DB columns are never exposed here.
    */
    'request_aliases' => [
        'po_number' => 'customer_po_no',
        'po_no' => 'customer_po_no',
        'note' => 'comments',
        'notes' => 'comments',
        'lines.*.qty' => 'lines.*.qty_ordered',
        'lines.*.quantity' => 'lines.*.qty_ordered',
        'lines.*.sku' => 'lines.*.item_code',
        'lines.*.code' => 'lines.*.item_code',
    ],
];
