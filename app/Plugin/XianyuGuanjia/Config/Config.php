<?php
declare(strict_types=1);

return [
    'STATUS' => '0',
    // 闲管家应用概况里的 AppKey / AppSecret
    'app_id' => '677859093659717',
    'app_secret' => 'wK63PxlOBaY9NoqMksLeZySzGIW25ifA',
    // 我方（货源平台）商户ID / 密钥，随便设一组，填到闲管家「货源授权信息」里
    'mch_id' => '1001',
    'mch_secret' => 'o9wl81dncmvby3ijpq7eur456zhgtaxs',
    // 返回给闲管家的模拟余额（分）
    'balance' => '999900',
    // 1=测试模式（不下真单，直接返回测试卡密），0=正式
    'test_mode' => '1',
    // 商品类型：2=卡密（当前实现），1=直充 3=券码 暂不支持
    'goods_type' => '2',
    // IP 白名单，逗号分隔，留空不限制
    'ip_allow' => '',
];
