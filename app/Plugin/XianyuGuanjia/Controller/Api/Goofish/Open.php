<?php
declare(strict_types=1);

namespace App\Plugin\XianyuGuanjia\Controller\Api\Goofish;

use App\Plugin\XianyuGuanjia\Service\Gateway;

class Open
{
    /** POST /goofish/open/info 查询平台信息 */
    public function info(): array
    {
        return Gateway::run(static function (array $body, array $cfg): array {
            return [
                'app_id' => (int)($cfg['app_id'] ?? 0),
                'features' => [
                    'is_support_order_refund' => false,
                    'is_support_goods_notify' => false,
                    'is_support_loss_purchase' => false,
                ],
            ];
        });
    }
}
