<?php

return [
    [
        'title' => 'clientarea_auth_community_group_buy',
        'url' => '',
        'child' => [
            [
                'title' => 'clientarea_auth_community_group_buy_access',
                'url' => '',
                'auth_rule' => [
                    'IndexController::overview', 'IndexController::groups', 'IndexController::memberships', 'IndexController::groupDetail', 'IndexController::share',
                    'IndexController::createGroup', 'IndexController::joinGroup',
                    'IndexController::quote', 'IndexController::checkout',
                ],
                'auth_rule_title' => [
                    'clientarea_auth_community_group_buy_overview',
                    'clientarea_auth_community_group_buy_groups',
                    'clientarea_auth_community_group_buy_memberships',
                    'clientarea_auth_community_group_buy_group_detail',
                    'clientarea_auth_community_group_buy_share',
                    'clientarea_auth_community_group_buy_create',
                    'clientarea_auth_community_group_buy_join',
                    'clientarea_auth_community_group_buy_quote',
                    'clientarea_auth_community_group_buy_checkout',
                ],
            ],
        ],
    ],
];
