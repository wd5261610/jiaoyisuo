<?php
// 公共函数（TP8 版）
use think\facade\Db;

/**
 * 读取旧站原生 session（与旧站共用登录态）
 */
function old_session($key, $default = null)
{
    if (PHP_SESSION_ACTIVE !== session_status()) {
        session_start();
    }
    return isset($_SESSION[$key]) ? $_SESSION[$key] : $default;
}

/**
 * 当前登录会员
 */
function current_member()
{
    $mid = (int) old_session('mid');
    if (!$mid) {
        return null;
    }
    return Db::name('member')->where('id', $mid)->find();
}

/**
 * 写入币种流水（对应旧站 account_log）
 * @param string $username 会员编号（手机号）
 * @param float  $num      数量
 * @param string $desc     备注
 * @param int    $isAdd    1 增加 0 减少
 * @param int    $type     流水类型
 * @return bool
 */
function add_jinbi_log($username, $num, $desc, $isAdd = 0, $type = 0, $jid = 0)
{
    $num = (float) $num;
    if ($num <= 0 || empty($username)) {
        return false;
    }
    $member = Db::name('member')->where('username', $username)->find();
    if (!$member) {
        return false;
    }
    // 与旧站一致：调用前余额已完成加减，此处记录当前余额
    $balance = $member['jinbi'];
    Db::name('jinbidetail')->insert([
        'jid'        => $jid,
        'type'       => $type,
        'member'     => $username,
        'adds'       => $isAdd ? $num : 0,
        'reduce'     => $isAdd ? 0 : $num,
        'balance'    => $balance,
        'addtime'    => time(),
        'statustime' => 0,
        'desc'       => $desc,
        'status'     => 1,
    ]);
    return true;
}

/**
 * 兼容旧站模板的 U() 地址生成
 * 支持 U('Index/Shop/plist')、U('Shop/search',['cid'=>1])、U(GROUP_NAME.'/Shop/x',...)
 */
function U($url = '', $params = [])
{
    $url = (string) $url;
    if ($url === '' || strpos($url, 'http') === 0) {
        return $url;
    }
    $path = ltrim(str_replace('\\', '/', $url), '/');
    if (strpos($path, 'index.php/') === 0) {
        return '/' . $path;
    }
    $parts = explode('/', $path);
    if (count($parts) >= 3) {
        array_shift($parts);
    }
    $controller = isset($parts[0]) ? $parts[0] : '';
    $action     = isset($parts[1]) ? $parts[1] : '';
    // new 为 PHP 保留字，实际控制器为 News
    if (strtolower($controller) === 'new') {
        $controller = 'news';
    }
    // 驼峰控制器转下划线地址（PersonalSet -> personal_set），与 TP8 控制器解析一致
    $controller = strtolower(preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $controller));
    $result     = '/index.php/index/' . $controller . ($action !== '' ? '/' . $action : '');
    if (!empty($params) && is_array($params)) {
        $qs = http_build_query($params);
        if ($qs !== '') {
            $result .= '?' . $qs;
        }
    }

    return $result;
}

/**
 * 兼容旧站 S() 缓存（购物车等）
 */
function S($name, $value = null)
{
    $key = 'pco_s_' . md5((string) $name);
    if ($value === null) {
        return \think\facade\Cache::get($key);
    }
    if ($value === '' || $value === false) {
        \think\facade\Cache::delete($key);

        return true;
    }
    \think\facade\Cache::set($key, $value, 86400);

    return true;
}

if (!defined('GROUP_NAME')) {
    define('GROUP_NAME', 'Index');
}

/**
 * 写入冻结币流水（对应旧站 ds_qjinbidetail / account_log4）
 */
function add_qjinbi_log($username, $num, $desc, $isAdd = 0, $type = 0)
{
    $num = (float) $num;
    if ($num <= 0 || empty($username)) {
        return false;
    }
    $member = Db::name('member')->where('username', $username)->find();
    if (!$member) {
        return false;
    }
    Db::name('qjinbidetail')->insert([
        'type'       => $type,
        'member'     => $username,
        'adds'       => $isAdd ? $num : 0,
        'reduce'     => $isAdd ? 0 : $num,
        'balance'    => $member['qjinbi'],
        'addtime'    => time(),
        'statustime' => 0,
        'desc'       => $desc,
        'status'     => 1,
    ]);

    return true;
}

/**
 * 写入余额流水（对应旧站 ds_emoneydetail）
 */
function add_emoney_log($username, $mode, $amount, $balance, $remark, $type = 1)
{
    Db::name('emoneydetail')->insert([
        'member'    => $username,
        'mode'      => $mode,
        'amount'    => $amount,
        'shouxufei' => 0,
        'koujinbi'  => 0,
        'balance'   => $balance,
        'charge'    => 0,
        'type'      => $type,
        'name'      => '',
        'images'    => '',
        'remark'    => $remark,
        'addtime'   => time(),
    ]);
}

/**
 * 短信验证码校验（对应旧站 sms_code_verify）
 * @return array ['status'=>1|-1,'msg'=>...]
 */
function sms_code_verify($mobile, $code, $sessionId)
{
    $row = Db::name('sms_log')
        ->where('mobile', $mobile)
        ->where('session_id', $sessionId)
        ->where('code', $code)
        ->order('id', 'desc')
        ->find();
    if (!$row) {
        return ['status' => -1, 'msg' => '手机验证码不匹配'];
    }
    $timeout = (int) config('pco.CODE_GQ');
    if ($timeout > 0 && (time() - (int) $row['add_time']) > $timeout) {
        return ['status' => -1, 'msg' => '手机验证码超时'];
    }

    return ['status' => 1, 'msg' => '验证成功'];
}

/**
 * 双轨自动排位：从推荐人开始按左优先广度优先找空位
 */
function member_find_slot($recommend)
{
    if (empty($recommend)) {
        return false;
    }
    $queue   = [$recommend];
    $visited = [];
    while ($queue) {
        if (count($visited) > 5000) {
            break;
        }
        $current = array_shift($queue);
        if ($current === null || $current === '' || isset($visited[$current])) {
            continue;
        }
        $visited[$current] = 1;
        $m = Db::name('member')->where('username', $current)->find();
        if (!$m) {
            continue;
        }
        if (empty($m['left'])) {
            return ['pid' => $m['id'], 'parent' => $m['username'], 'pos' => 'left'];
        }
        if (empty($m['right'])) {
            return ['pid' => $m['id'], 'parent' => $m['username'], 'pos' => 'right'];
        }
        $queue[] = $m['left'];
        $queue[] = $m['right'];
    }

    return false;
}

/**
 * 写入排位关系（对应旧站 member_place）
 */
function member_place($username, $recommend)
{
    if (empty($username) || empty($recommend)) {
        return false;
    }
    $slot = member_find_slot($recommend);
    if (!$slot) {
        return false;
    }
    Db::name('member')->where('id', $slot['pid'])->update([$slot['pos'] => $username]);
    Db::name('member')->where('username', $username)->update(['fparent' => $slot['parent']]);

    return $slot;
}

/**
 * 所有上级团队人数 +1（对应旧站 mmtjrennumadd）
 */
function mmtjrennumadd($parentId)
{
    if (!$parentId) {
        return false;
    }
    $parent = Db::name('member')->where('id', $parentId)->find();
    if (!$parent) {
        return false;
    }
    Db::name('member')->where('id', $parentId)->inc('gamecount', 1)->update();
    if (!empty($parent['parent_id'])) {
        mmtjrennumadd((int) $parent['parent_id']);
    }

    return true;
}

/**
 * 金额格式化（兼容旧站模板过滤器 |four_number / |two_number）
 */
function four_number($number)
{
    return number_format((float) $number, 4);
}

function two_number($number)
{
    return number_format((float) $number, 2);
}

/**
 * 会员等级名称（对应旧站 group()）
 */
function group($level)
{
    $level = (int) $level;
    if ($level <= 0) {
        return '未认证';
    }
    $name = Db::name('member_group')->where('level', $level)->value('name');

    return $name ?: '未认证';
}

/**
 * 发送短信验证码（对应旧站 sms_log）
 * 每日最多 5 条，CODE_CF 秒内不可重复发送
 */
function sms_log($mobile, $code, $sessionId)
{
    $start = strtotime(date('Y-m-d 00:00:01'));
    $end   = strtotime(date('Y-m-d 23:59:59'));
    $count = Db::name('sms_log')->where('mobile', $mobile)
        ->where('add_time', '>', $start)->where('add_time', '<', $end)->count();
    if ($count >= 5) {
        return ['status' => -1, 'msg' => '超出每日发送次数'];
    }

    $last = Db::name('sms_log')->where('mobile', $mobile)->where('session_id', $sessionId)->order('id desc')->find();
    $cf   = (int) config('pco.CODE_CF');
    if ($last && $cf > 0 && (time() - (int) $last['add_time']) < $cf) {
        return ['status' => -1, 'msg' => $cf . '秒内不允许重复发送'];
    }

    $appkey = (string) config('pco.CODE_APIKEY');
    if ($appkey === '') {
        return ['status' => -1, 'msg' => '短信服务未配置'];
    }

    $qycode  = rand(111111, 999999);
    $content = '您的验证码是' . $qycode . '【MHC会员】';
    $url     = 'http://api.jisuapi.com/sms/send?appkey=' . $appkey
        . '&mobile=' . urlencode($mobile) . '&content=' . urlencode($content);

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_ENCODING, 'gzip,deflate');
    $return = curl_exec($ch);
    curl_close($ch);

    if ($return === false || trim((string) $return) !== '0') {
        return ['status' => -1, 'msg' => '发送失败'];
    }

    Db::name('sms_log')->insert([
        'mobile'     => $mobile,
        'code'       => $qycode,
        'add_time'   => time(),
        'session_id' => $sessionId,
    ]);

    return ['status' => 1, 'msg' => '发送成功'];
}
