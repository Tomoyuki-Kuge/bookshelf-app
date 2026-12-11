<?php

/** 書き込みAPIをBearerトークンだけで認証し、作成から30日で失効させる。 */

return [
    'guard' => [],
    'expiration' => 43200,
    'routes' => false,
];
