<?php
/**
 * Web3 钱包
 */
class WalletAction extends CommonAction {

    /** 钱包页面 */
    public function index() {
        $m = M('member')->where(array('id' => $_SESSION['mid']))->find();
        $this->assign('wallet_address', $m ? $m['wallet_address'] : '');
        $this->display();
    }

    /** 绑定钱包地址 */
    public function bind() {
        if (!IS_POST) {
            $this->ajaxReturn(array('status' => 0, 'info' => '请求方式错误'));
        }
        $addr = trim($_POST['address']);
        if (!preg_match('/^0x[a-fA-F0-9]{40}$/', $addr)) {
            $this->ajaxReturn(array('status' => 0, 'info' => '钱包地址格式不正确'));
        }
        $exists = M('member')->where(array('wallet_address' => $addr, 'id' => array('neq', $_SESSION['mid'])))->find();
        if ($exists) {
            $this->ajaxReturn(array('status' => 0, 'info' => '该钱包地址已被其他账号绑定'));
        }
        M('member')->where(array('id' => $_SESSION['mid']))->save(array('wallet_address' => $addr));
        $this->ajaxReturn(array('status' => 1, 'info' => '绑定成功'));
    }

    /** 解绑钱包地址 */
    public function unbind() {
        if (!IS_POST) {
            $this->ajaxReturn(array('status' => 0, 'info' => '请求方式错误'));
        }
        M('member')->where(array('id' => $_SESSION['mid']))->save(array('wallet_address' => ''));
        $this->ajaxReturn(array('status' => 1, 'info' => '已解绑'));
    }
}
?>
