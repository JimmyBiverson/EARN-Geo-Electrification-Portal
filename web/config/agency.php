<?php

return [
    'central-admin' => ['network' => 'edit', 'proposals' => 'edit', 'reports' => 'edit', 'regulation' => 'edit', 'off-grid' => 'edit'],
    'memd' => ['network' => 'edit', 'proposals' => 'edit', 'reports' => 'edit', 'regulation' => 'view', 'off-grid' => 'edit'],
    'era' => ['network' => 'view', 'proposals' => 'view', 'reports' => 'view', 'regulation' => 'edit', 'off-grid' => 'edit'],
    'uedcl' => ['network' => 'edit', 'proposals' => 'edit', 'reports' => 'edit', 'regulation' => 'view', 'off-grid' => 'view'],
    'uetcl' => ['network' => 'edit', 'proposals' => 'view', 'reports' => 'view', 'regulation' => 'view', 'off-grid' => 'view'],
    'community' => ['network' => 'view', 'proposals' => 'view', 'reports' => 'own', 'off-grid' => 'view'],
    'district' => ['network' => 'view', 'proposals' => 'view', 'reports' => 'own', 'off-grid' => 'view'],
    'off-grid' => ['network' => 'view', 'proposals' => 'view', 'reports' => 'unserved', 'regulation' => 'view', 'off-grid' => 'edit-own'],
];
