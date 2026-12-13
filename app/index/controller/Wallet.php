<?php
namespace app\index\controller;

use think\facade\Db;

/**
 * Web3 钱包（由旧站 Index:Wallet 迁移）
 */
class Wallet
{
    protected $middleware = [
        \app\index\middleware\Auth::class,
    ];

    public function index()
    {
        $member = current_member();
        $addr   = trim((string) $member['wallet_address']);

        return view('wallet/index', [
            'wallet_address' => $addr,
            'bound_text'     => $addr === '' ? '未绑定' : $addr,
        ]);
    }

    public function bind()
    {
        if (!request()->isPost()) {
            return json(['status' => 0, 'info' => '请求方式错误']);
        }
        $mid  = (int) old_session('mid');
        $addr = trim((string) input('post.address', ''));
        if (!preg_match('/^0x[a-fA-F0-9]{40}$/', $addr)) {
            return json(['status' => 0, 'info' => '钱包地址格式不正确']);
        }
        $exists = Db::name('member')->where('wallet_address', $addr)->where('id', '<>', $mid)->value('id');
        if ($exists) {
            return json(['status' => 0, 'info' => '该钱包地址已被其他账号绑定']);
        }
        Db::name('member')->where('id', $mid)->update(['wallet_address' => $addr]);

        return json(['status' => 1, 'info' => '绑定成功']);
    }

    public function unbind()
    {
        if (!request()->isPost()) {
            return json(['status' => 0, 'info' => '请求方式错误']);
        }
        Db::name('member')->where('id', (int) old_session('mid'))->update(['wallet_address' => '']);

        return json(['status' => 1, 'info' => '已解绑']);
    }
}
