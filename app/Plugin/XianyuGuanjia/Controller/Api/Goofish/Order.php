<?php
declare(strict_types=1);

namespace App\Plugin\XianyuGuanjia\Controller\Api\Goofish;

use App\Plugin\XianyuGuanjia\Service\Gateway;
use App\Plugin\XianyuGuanjia\Service\OrderService;

class Order
{
    /** POST /goofish/order/detail 查询订单详情 */
    public function detail(): array
    {
        return Gateway::run(static fn(array $body, array $cfg): array => OrderService::detail($body));
    }
}
