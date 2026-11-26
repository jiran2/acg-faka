<?php
declare(strict_types=1);

namespace App\Plugin\XianyuGuanjia\Service;

final class GatewayError extends \Exception
{
    public function __construct(int $code, string $message)
    {
        parent::__construct($message, $code);
    }
}
