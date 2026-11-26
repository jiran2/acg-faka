<?php
declare(strict_types=1);

return [
    ["title" => "闲管家 AppKey (app_id)", "name" => "app_id", "type" => "input", "placeholder" => "闲管家-应用概况-AppKey"],
    ["title" => "闲管家 AppSecret", "name" => "app_secret", "type" => "input", "placeholder" => "闲管家-应用概况-AppSecret"],
    ["title" => "我方商户ID (mch_id)", "name" => "mch_id", "type" => "input", "placeholder" => "填到闲管家货源授权信息里，如 1001"],
    ["title" => "我方商户密钥 (mch_secret)", "name" => "mch_secret", "type" => "input", "placeholder" => "填到闲管家货源授权信息里"],
    ["title" => "模拟余额（分）", "name" => "balance", "type" => "input", "placeholder" => "999900 = 9999 元"],
    ["title" => "测试模式", "name" => "test_mode", "type" => "switch", "text" => "开启后不下真单，返回测试卡密"],
    ["title" => "商品类型", "name" => "goods_type", "type" => "select", "options" => ["2" => "卡密商品"], "default" => "2"],
    ["title" => "IP 白名单", "name" => "ip_allow", "type" => "textarea", "placeholder" => "逗号分隔，留空不限制（建议填闲管家IP段）"],
];
