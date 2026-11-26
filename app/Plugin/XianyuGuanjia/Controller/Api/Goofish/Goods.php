<?php
declare(strict_types=1);

namespace App\Plugin\XianyuGuanjia\Controller\Api\Goofish;

use App\Plugin\XianyuGuanjia\Service\Gateway;
use App\Plugin\XianyuGuanjia\Service\GoodsService;

class Goods
{
    /** POST /goofish/goods/list 查询商品列表 */
    public function list(): array
    {
        return Gateway::run(static fn(array $body, array $cfg): array => GoodsService::list($body));
    }

    /** POST /goofish/goods/detail 查询商品详情 */
    public function detail(): array
    {
        return Gateway::run(static fn(array $body, array $cfg): array => GoodsService::detail($body));
    }
}
