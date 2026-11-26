<?php
declare(strict_types=1);

namespace App\Plugin\XianyuGuanjia\Service;

use Kernel\Consts\Base;
use Kernel\Util\Context;

/**
 * 闲管家「虚拟货源-自研系统」网关：验签、日志、统一响应。
 * 签名：md5(app_id,app_secret,md5(bodyString),timestamp,mch_id,mch_secret)
 */
final class Gateway
{
    private const LOG_FILE = '/runtime.log';

    public static function config(): array
    {
        $cfg = \App\Util\Plugin::getConfig('XianyuGuanjia');
        return is_array($cfg) ? $cfg : [];
    }

    /**
     * 执行一次网关请求：验签 → 业务 → 统一响应
     */
    public static function run(callable $business): array
    {
        $start = microtime(true);
        $route = (string)Context::get(Base::ROUTE);
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        $bodyRaw = (string)file_get_contents('php://input');

        try {
            $cfg = self::config();
            $error = self::verify($cfg, $_GET, $bodyRaw, $ip);
            if ($error !== null) {
                self::log($route, $ip, $bodyRaw, $error, $start);
                return $error;
            }
            $body = $bodyRaw === '' ? [] : (array)json_decode($bodyRaw, true);
            $data = $business($body, $cfg);
            $resp = ['code' => 0, 'msg' => 'OK', 'data' => $data];
        } catch (GatewayError $e) {
            $resp = ['code' => $e->getCode() ?: 1, 'msg' => $e->getMessage()];
        } catch (\Throwable $e) {
            $resp = ['code' => 500, 'msg' => 'Internal Server Error: ' . $e->getMessage()];
        }

        self::log($route, $ip, $bodyRaw, $resp, $start);
        return $resp;
    }

    private static function verify(array $cfg, array $query, string $bodyRaw, string $ip): ?array
    {
        // IP 白名单（留空不限制）
        $allow = trim((string)($cfg['ip_allow'] ?? ''));
        if ($allow !== '' && !self::ipAllowed($ip, $allow)) {
            return ['code' => 403, 'msg' => '访问IP不在IP白名单内'];
        }

        $mchId = (string)($query['mch_id'] ?? '');
        $timestamp = (string)($query['timestamp'] ?? '');
        $sign = strtolower((string)($query['sign'] ?? ''));
        if ($mchId === '' || $timestamp === '' || $sign === '') {
            return ['code' => 401, 'msg' => '签名错误：缺少 mch_id/timestamp/sign'];
        }
        if (abs(time() - (int)$timestamp) > 300) {
            return ['code' => 408, 'msg' => '时间戳已超过有效期'];
        }
        if ($mchId !== (string)($cfg['mch_id'] ?? '')) {
            return ['code' => 1000, 'msg' => '商户不存在'];
        }

        // body 原样参与签名；空 body 兼容 md5('{}') / md5('')
        $candidates = [$bodyRaw];
        if (trim($bodyRaw) === '') {
            $candidates = ['{}', ''];
        }
        foreach ($candidates as $raw) {
            $plain = implode(',', [
                (string)($cfg['app_id'] ?? ''),
                (string)($cfg['app_secret'] ?? ''),
                md5($raw),
                $timestamp,
                $mchId,
                (string)($cfg['mch_secret'] ?? ''),
            ]);
            if (hash_equals(md5($plain), $sign)) {
                return null;
            }
        }
        return ['code' => 401, 'msg' => '签名错误'];
    }

    private static function ipAllowed(string $ip, string $allow): bool
    {
        foreach (explode(',', $allow) as $item) {
            $item = trim($item);
            if ($item === '') {
                continue;
            }
            if (str_contains($item, '-')) {
                [$from, $to] = array_map('trim', explode('-', $item, 2));
                if (self::ip2long($ip) !== null && self::ip2long($from) !== null && self::ip2long($to) !== null) {
                    $v = self::ip2long($ip);
                    if ($v >= self::ip2long($from) && $v <= self::ip2long($to)) {
                        return true;
                    }
                }
                continue;
            }
            if ($item === $ip) {
                return true;
            }
        }
        return false;
    }

    private static function ip2long(string $ip): ?int
    {
        $long = ip2long($ip);
        return $long === false ? null : $long;
    }

    private static function log(string $route, string $ip, string $body, array $resp, float $start): void
    {
        try {
            $line = sprintf(
                "[%s] %s ip=%s cost=%dms code=%s body=%s resp=%s\n",
                date('Y-m-d H:i:s'),
                $route,
                $ip,
                (int)round((microtime(true) - $start) * 1000),
                (string)($resp['code'] ?? ''),
                mb_substr(preg_replace('/\s+/', ' ', $body) ?? '', 0, 1000),
                mb_substr(json_encode($resp, JSON_UNESCAPED_UNICODE) ?: '', 0, 2000)
            );
            file_put_contents(BASE_PATH . '/app/Plugin/XianyuGuanjia/runtime.log', $line, FILE_APPEND | LOCK_EX);
        } catch (\Throwable) {
        }
    }
}
