<?php

return [
    'mapping_versions' => [
        'orders' => 'mp.orders.v1',
    ],

    'orders' => [
        'columns' => [
        ],

        'defaults' => [
            'currency' => 'MYR',
        ],

        'value_maps' => [
            'order_status' => [
                'NEW' => 'completed',
                'VOID' => 'voided',
            ],
            // 'channel' => [
            //     'dinein' => 'dine_in',
            //     'takeaway' => 'takeaway',
            //     'grab' => 'grab',
            // ],
        ],
    ],
];
