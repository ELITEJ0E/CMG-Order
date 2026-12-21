<?php

return [
    'mapping_versions' => [
        'orders' => 'eios.orders.v1',
        'order_items' => 'eios.order_items.v1',
        'products' => 'eios.products.v1',
        'outlets' => 'eios.outlets.v1',
    ],

    'orders' => [
        'columns' => [
            'source_order_id' => 'ORT_ORDER_ID',
            'source_outlet_id' => 'ORT_STORE_ID',
            'source_outlet_name' => 'ORT_STORENAME',
            'business_date' => ['source' => 'ORT_DATE', 'cast' => 'date'],
            'ordered_at' => ['transform' => 'datetime_from_parts', 'sources' => ['ORT_DATE', 'ORT_TIME'], 'cast' => 'datetime'],
            'total_amount' => ['source' => 'ORT_GRANDTOTAL', 'cast' => 'decimal'],
            'total_before_rounding_amount' => ['source' => 'ORT_TOTAL_BEF_ROUND', 'cast' => 'decimal'],
            'rounding_amount' => ['transform' => 'subtract', 'sources' => ['ORT_GRANDTOTAL', 'ORT_TOTAL_BEF_ROUND'], 'cast' => 'decimal'],
            'subtotal_amount' => 'ORT_SUBTOTAL',
            // gross amount needs order_items aggregation
            // 'gross_amount' => ['transform' => 'subtract', 'sources' => ['ORT_SUBTOTAL', 'discount_amount'], 'cast' => 'decimal'],
            'tax_amount' => ['transform' => 'sum', 'sources' => ['ORT_TAX1', 'ORT_TAX2'], 'cast' => 'decimal'],
            'order_status' => ['source' => 'ORT_STATUS', 'value_map' => 'order_status', 'default' => 'unknown'],
            'channel' => ['source' => 'ORT_CUSTID', 'value_map' => 'channel', 'default' => 'unknown'],
            'order_type' => ['source' => 'ORT_ORDER_TYPE', 'value_map' => 'order_type', 'default' => 'unknown'],
            'payment_method' => 'ORT_PAYBY',
            'source_channel' => 'ORT_CUSTID',
            'source_order_status' => 'ORT_STATUS',
            'source_payment_method' => 'ORT_PAYBY',
        ],

        'defaults' => [
            'currency' => 'MYR',
        ],

        'value_maps' => [
            'order_status' => [
                'NEW' => 'completed',
                'VOID' => 'voided',
            ],
            'channel' => [
                '0' => 'store',
                'GRAB' => 'grab',
                'MOBILE' => 'mobile',
            ],
            'order_type' => [
                'DELIVERY NOW' => 'delivery_now',
                'DELIVERY TIMED' => 'delivery_timed',
                'DINEIN NOW' => 'dinein_now',
                'PICK UP NOW' => 'pickup_now',
                'PICK UP TIMED' => 'pickup_timed',
                'PICKUP NOW' => 'pickup_now',
                'TAKEAWAY NOW' => 'takeaway_now',
                'TAKEAWAY TIMED' => 'takeaway_timed',
            ],
        ],
    ],
    'order_items' => [
        'columns' => [
            'source_order_item_id' => ['transform' => 'concat', 'separator' => '|', 'sources' => ['ODT_DATE', 'ODT_STORE_ID', 'ODT_ORDERID', 'ODT_SEQ', 'ODT_SEQ_SUB']],
            'source_order_id' => 'ODT_ORDERID',
            'source_outlet_id' => 'ODT_STORE_ID',
            'source_line_seq' => 'ODT_SEQ',
            'source_line_sub_seq' => 'ODT_SEQ_SUB',
            'business_date' => ['source' => 'ODT_DATE', 'cast' => 'date'],
            'source_product_id' => 'ODT_ITEMID',
            'source_item_status' => 'ODT_ITEM_ID_STATUS',
            'category_name' => 'ODT_MENU_GRP',
            'quantity' => ['source' => 'ODT_QTY', 'cast' => 'decimal'],
            'unit_price' => ['source' => 'ODT_PRICE', 'cast' => 'decimal'],
            'gross_amount' => ['source' => 'ODT_TOTAL', 'cast' => 'decimal'],
            'line_total_amount' => ['source' => 'ODT_TOTAL', 'cast' => 'decimal'],
            'item_status' => ['transform' => 'constant', 'value' => 'active'],
        ],

        'defaults' => [
            'item_status' => 'active',
        ],

        'value_maps' => [],
    ],

    'products' => [
        'columns' => [
            'source_product_id' => 'PRODUCT_ID',
            'source_product_code' => 'PRODUCT_CODE',
            'source_product_type' => 'PRODUCT_TYPE',
            'source_product_subcategory' => 'PRODUCT_SUB',
            'source_product_name' => 'PRODUCT_NAME',
            'source_product_category' => 'PRODUCT_GROUP',
        ],

        'defaults' => [],

        'value_maps' => [],
    ],

    'outlets' => [
        'columns' => [
            'id' => 'StoreID',
            'source_outlet_id' => 'StoreID',
            'outlet_name' => 'StoreAbb',
            'outlet_status' => 'StoreActive',
        ],

        'defaults' => [],

        'value_maps' => [],
    ],
];
