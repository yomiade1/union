<?php

declare(strict_types=1);

return [
    'name' => 'Blog',
    'label' => 'blog.module.label',
    'version' => '1.0.0',
    'requires' => [],
    'routes' => ['web' => 'routes/web.php'],
    'permissions' => ['blog.post.view', 'blog.post.manage'],
];
