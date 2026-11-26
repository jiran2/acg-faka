<?php
declare(strict_types=1);

namespace App\Plugin\XianyuGuanjia\Service;

use App\Model\Commodity;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * 商品映射：acg-faka 商品 → 闲管家「卡密商品」
 * goods_no 使用商品编码 code（唯一、稳定，不随自增ID变化）
 */
final class GoodsService
{
    public static function list(array $body): array
    {
        $keyword = trim((string)($body['keyword'] ?? ''));
        $pageNo = max(1, (int)($body['page_no'] ?? 1));
        $pageSize = min(100, max(1, (int)($body['page_size'] ?? 50)));

        $query = Commodity::query()->where('status', 1)->where('api_status', 1);
        if ($keyword !== '') {
            $query->where(function ($w) use ($keyword): void {
                $w->where('name', 'like', '%' . $keyword . '%')->orWhere('code', $keyword);
            });
        }

        $count = (int)(clone $query)->count();
        $rows = $query->orderByDesc('id')->forPage($pageNo, $pageSize)->get();

        $list = [];
        foreach ($rows as $commodity) {
            $list[] = self::detailOf($commodity);
        }
        return ['list' => $list, 'count' => $count];
    }

    public static function detail(array $body): array
    {
        $goodsNo = (string)($body['goods_no'] ?? '');
        if ($goodsNo === '') {
            throw new GatewayError(1201, '下单参数错误：缺少 goods_no');
        }
        $commodity = Commodity::query()->where('code', $goodsNo)->first();
        if (!$commodity) {
            throw new GatewayError(1100, '商品不存在');
        }
        if ((int)$commodity->status !== 1) {
            throw new GatewayError(1101, '商品不可用');
        }
        return self::detailOf($commodity);
    }

    public static function detailOf(Commodity $commodity): array
    {
        return [
            'goods_no' => (string)$commodity->code,
            'goods_type' => 2,
            'goods_name' => (string)$commodity->name,
            'price' => (int)round(((float)$commodity->price) * 100),
            'stock' => self::stock($commodity),
            'status' => ((int)$commodity->status === 1) ? 1 : 2,
            'update_time' => self::timestamp($commodity->update_time ?? $commodity->create_time ?? null),
            'template' => [],
        ];
    }

    /**
     * 库存：对接商品读上游商品池；本地卡密读未售卡
     */
    public static function stock(Commodity $commodity): int
    {
        $dockGoodsId = (int)($commodity->dock_g_id ?? 0);
        if ($dockGoodsId > 0) {
            $stock = DB::table('third_dock_goods')->where('id', $dockGoodsId)->value('stock');
            if ($stock !== null) {
                return max(0, (int)$stock);
            }
        }
        return (int)DB::table('card')->where('commodity_id', $commodity->id)->where('status', 0)->count();
    }

    private static function timestamp(mixed $value): int
    {
        if (empty($value)) {
            return time();
        }
        $ts = strtotime((string)$value);
        return $ts === false ? time() : $ts;
    }
}
