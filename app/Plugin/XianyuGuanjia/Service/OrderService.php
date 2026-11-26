<?php
declare(strict_types=1);

namespace App\Plugin\XianyuGuanjia\Service;

use App\Model\Commodity;
use App\Model\Order;
use App\Model\Pay;
use App\Consts\Hook;

/**
 * 订单映射：
 * - 闲管家传入管家订单号 order_no，我们落库到 order.request_no 做幂等
 * - 本地订单号写入 order.trade_no，回传给闲管家作为 out_order_no
 * - 创建后触发 acg-faka 的 USER_API_ORDER_PAY_AFTER 钩子，
 *   第三方对接（ThirdDockManage）会自动向上游采购并回填卡密
 */
final class OrderService
{
    public static function create(array $body, array $cfg): array
    {
        $orderNo = (string)($body['order_no'] ?? '');
        $goodsNo = (string)($body['goods_no'] ?? '');
        $quantity = max(1, (int)($body['buy_quantity'] ?? 1));

        if ($orderNo === '' || $goodsNo === '') {
            throw new GatewayError(1201, '下单参数错误：缺少 order_no 或 goods_no');
        }

        // 幂等：同一个管家订单号只下一次
        $exist = Order::query()->where('request_no', $orderNo)->first();
        if ($exist) {
            return self::payload($exist);
        }

        $commodity = Commodity::query()->where('code', $goodsNo)->first();
        if (!$commodity) {
            throw new GatewayError(1100, '商品不存在');
        }
        if ((int)$commodity->status !== 1) {
            throw new GatewayError(1101, '商品不可用');
        }

        $isDock = (int)($commodity->dock_g_id ?? 0) > 0;
        if (!$isDock && GoodsService::stock($commodity) < $quantity) {
            throw new GatewayError(1102, '商品库存不足');
        }

        $amount = round(((float)$commodity->price) * $quantity, 2);
        $maxAmount = (int)($body['max_amount'] ?? 0); // 分，0/未传=不校验
        if ($maxAmount > 0 && (int)round($amount * 100) > $maxAmount) {
            throw new GatewayError(1202, '下单金额低于成本价');
        }

        $order = new Order();
        $order->owner = 0;
        $order->user_id = 0;
        $order->trade_no = self::tradeNo();
        $order->request_no = $orderNo;
        $order->amount = $amount;
        $order->commodity_id = (int)$commodity->id;
        $order->card_num = $quantity;
        $order->pay_id = self::payId();
        $order->create_time = date('Y-m-d H:i:s');
        $order->create_ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        $order->create_device = 0;
        $order->pay_time = date('Y-m-d H:i:s');
        $order->status = 1;
        $order->delivery_status = 0;
        $order->cost = 0;
        $order->rent = round(((float)($commodity->factory_price ?? 0)) * $quantity, 2);
        $order->contact = mb_substr('闲管家-' . (string)($body['biz_order_no'] ?? ''), 0, 32);
        $order->widget = null;
        $order->save();

        $testMode = (string)($cfg['test_mode'] ?? '0') === '1';
        if ($testMode) {
            $cards = [];
            for ($i = 1; $i <= $quantity; $i++) {
                $cards[] = 'TEST-' . $order->trade_no . '-' . $i;
            }
            $order->secret = implode("\n", $cards);
            $order->delivery_status = 1;
            $order->dock_status = 0;
            $order->save();
        } else {
            // 触发核心「订单已支付」钩子：第三方对接插件会向上游下单并回填卡密
            $pay = Pay::query()->find($order->pay_id);
            hook(Hook::USER_API_ORDER_PAY_AFTER, $commodity, $order, $pay);
            $order->refresh();
        }

        return self::payload($order);
    }

    public static function detail(array $body): array
    {
        $orderNo = (string)($body['order_no'] ?? '');
        $outOrderNo = (string)($body['out_order_no'] ?? '');
        if ($orderNo === '' && $outOrderNo === '') {
            throw new GatewayError(1201, '下单参数错误：order_no 与 out_order_no 至少传一个');
        }

        $order = $orderNo !== ''
            ? Order::query()->where('request_no', $orderNo)->first()
            : Order::query()->where('trade_no', $outOrderNo)->first();

        if (!$order) {
            throw new GatewayError(1200, '订单不存在');
        }

        $commodity = Commodity::query()->find((int)$order->commodity_id);
        $cards = self::cards($order);
        $status = self::status($order);

        return [
            'order_type' => 2,
            'order_no' => (string)$order->request_no,
            'out_order_no' => (string)$order->trade_no,
            'order_status' => $status,
            'order_amount' => (int)round(((float)$order->amount) * 100),
            'goods_no' => (string)($commodity->code ?? ''),
            'goods_name' => (string)($commodity->name ?? ''),
            'buy_quantity' => (int)$order->card_num,
            'order_time' => self::ts($order->create_time),
            'end_time' => $status === 10 ? 0 : self::ts($order->pay_time ?? $order->create_time),
            'card_items' => $cards,
            'remark' => $status === 30 ? '上游下单失败，请到站点后台核对' : '',
        ];
    }

    /**
     * 创建订单接口的返回体（字段略少于详情，文档要求即可）
     */
    private static function payload(Order $order): array
    {
        $status = self::status($order);
        $data = [
            'order_no' => (string)$order->request_no,
            'order_status' => $status,
            'order_amount' => (int)round(((float)$order->amount) * 100),
            'out_order_no' => (string)$order->trade_no,
            'order_time' => self::ts($order->create_time),
            'card_items' => self::cards($order),
            'remark' => $status === 30 ? '下单失败' : '',
        ];
        if ($status !== 10) {
            $data['end_time'] = self::ts($order->pay_time ?? $order->create_time);
        }
        return $data;
    }

    private static function status(Order $order): int
    {
        if ((int)$order->delivery_status === 1) {
            return 20;
        }
        if ((int)($order->dock_order_status ?? 0) === 3) {
            return 30;
        }
        return 10;
    }

    private static function cards(Order $order): array
    {
        $secret = trim((string)($order->secret ?? ''));
        if ($secret === '') {
            return [];
        }
        $cards = [];
        foreach (preg_split('/\r?\n/', $secret) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '') {
                $cards[] = ['card_pwd' => $line];
            }
        }
        return $cards;
    }

    private static function ts(mixed $value): int
    {
        if (empty($value)) {
            return time();
        }
        $ts = strtotime((string)$value);
        return $ts === false ? time() : $ts;
    }

    private static function tradeNo(): string
    {
        do {
            $no = date('YmdHis') . str_pad((string)random_int(0, 99999), 5, '0', STR_PAD_LEFT);
            $exists = Order::query()->where('trade_no', $no)->exists();
        } while ($exists);
        return $no;
    }

    private static function payId(): int
    {
        $id = (int)(Pay::query()->value('id') ?? 0);
        return $id > 0 ? $id : 1;
    }
}
