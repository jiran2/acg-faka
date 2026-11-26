<?php
declare(strict_types=1);

namespace App\Plugin\XianyuGuanjia\Controller\Api\Goofish\Order;

use App\Plugin\XianyuGuanjia\Service\Gateway;
use App\Plugin\XianyuGuanjia\Service\OrderService;

class Purchase
{
    /** POST /goofish/order/purchase/create 创建卡密订单 */
    public function create(): array
    {
        return Gateway::run(static fn(array $body, array $cfg): array => OrderService::create($body, $cfg));
    }
}
