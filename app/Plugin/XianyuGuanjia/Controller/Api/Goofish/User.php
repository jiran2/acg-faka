<?php
declare(strict_types=1);

namespace App\Plugin\XianyuGuanjia\Controller\Api\Goofish;

use App\Plugin\XianyuGuanjia\Service\Gateway;

class User
{
    /** POST /goofish/user/info 查询商户信息（余额，单位分） */
    public function info(): array
    {
        return Gateway::run(static function (array $body, array $cfg): array {
            $balance = (int)($cfg['balance'] ?? 0);
            if ($balance <= 0) {
                $balance = 100000;
            }
            return ['balance' => $balance];
        });
    }
}
