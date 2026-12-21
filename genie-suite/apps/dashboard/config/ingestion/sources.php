<?php

return [
    'eios' => [
        'label' => 'EIOS POS',
        'raw_connection' => 'raw_eios',
        'raw_schema' => 'raw_eios',
        'source_connection' => 'source_eios',
        'entities' => [
            'outlets' => [
                'type' => 'outlet',
                'source_table' => 'MasterStore',
                'source_key' => 'StoreID',
                'chunk_order' => ['StoreID'],
                'raw_mapping_version' => 'eios.raw.outlet.v1',
            ],
            'products' => [
                'type' => 'product',
                'source_table' => 'ORT_PRODUCT',
                'source_key' => 'PRODUCT_ID',
                'chunk_order' => ['PRODUCT_ID'],
                'raw_mapping_version' => 'eios.raw.product.v1',
            ],
            'orders' => [
                'type' => 'order',
                'source_table' => 'ort_odr_order',
                'source_key' => 'ORT_ORDER_ID',
                'chunk_order' => ['ORT_DATE', 'ORT_STORE_ID', 'ORT_ORDER_ID'],
                'date_column' => 'ORT_DATE',
                'outlet_column' => 'ORT_STORE_ID',
                'raw_mapping_version' => 'eios.raw.orders.v1',
                'item_aggregates' => [
                    'items_table' => 'ort_odt_orderdtl',
                    'order_key' => 'ODT_ORDERID',
                    'amount_column' => 'ODT_TOTAL',
                    'store_column' => 'ODT_STORE_ID',
                    'date_column' => 'ODT_DATE',
                ],
            ],
            'order_items' => [
                'type' => 'order_item',
                'source_table' => 'ort_odt_orderdtl',
                'source_key' => 'ODT_SEQ',
                'chunk_order' => ['ODT_DATE', 'ODT_STORE_ID', 'ODT_ORDERID', 'ODT_SEQ', 'ODT_SEQ_SUB'],
                'date_column' => 'ODT_DATE',
                'outlet_column' => 'ODT_STORE_ID',
                'raw_mapping_version' => 'eios.raw.order_items.v1',
                'query_filters' => [
                    ['column' => 'DATA_STAMP', 'operator' => '=', 'value' => 'ADD'],
                ],
                'order_header' => [
                    'table' => 'ort_odr_order',
                    'order_key' => 'ORT_ORDER_ID',
                    'date_column' => 'ORT_DATE',
                    'store_column' => 'ORT_STORE_ID',
                    'item_date_column' => 'ODT_DATE',
                    'item_store_column' => 'ODT_STORE_ID',
                    'item_order_key' => 'ODT_ORDERID',
                ],
            ],
        ],
    ],

    'mp' => [
        'label' => 'Marketplace',
        'raw_connection' => 'raw_mp',
        'raw_schema' => 'raw_mp',
        'source_connection' => 'source_mp',
        'entities' => [
        ],
    ],
];
