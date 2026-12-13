<?php
/**
 * 商城商品管理（上货）
 */
class GoodsAction extends CommonAction {

    /** 商品列表 */
    public function index() {
        $kw = trim($_GET['kw']);
        $map = array();
        if ($kw !== '') {
            $map['gname'] = array('like', '%' . $kw . '%');
        }
        import('ORG.Util.Page');
        $count = M('goods')->where($map)->count();
        $p = new Page($count, 20);
        $list = M('goods')->where($map)->order('gid desc')
            ->limit($p->firstRow . ',' . $p->listRows)->select();
        foreach ($list as $k => $v) {
            $list[$k]['sale_text'] = $v['issale'] ? '在售' : '下架';
            $list[$k]['uptime_text'] = $v['guptime'] ? date('Y-m-d H:i', $v['guptime']) : '-';
        }
        $this->assign('list', $list);
        $this->assign('page', $p->show());
        $this->assign('kw', $kw);
        $this->display();
    }

    /** 新增/编辑表单 */
    public function form() {
        $gid = intval($_GET['gid']);
        if ($gid) {
            $vo = M('goods')->where(array('gid' => $gid))->find();
            if (!$vo) {
                $this->error('商品不存在');
            }
            $this->assign('vo', $vo);
        }
        $this->display();
    }

    /** 保存商品 */
    public function save() {
        $gid = intval($_POST['gid']);
        $data = array(
            'gname'          => trim($_POST['gname']),
            'gintroduce'     => trim($_POST['gintroduce']),
            'goldprice'      => intval($_POST['goldprice']),
            'gprice'         => intval($_POST['gprice']),
            'goodnums'       => intval($_POST['goodnums']),
            'gspecifications' => trim($_POST['gspecifications']),
            'issale'         => intval($_POST['issale']),
            'guptime'        => time(),
        );
        if ($data['gname'] === '') {
            $this->error('商品名称不能为空');
        }
        if ($data['goldprice'] <= 0) {
            $this->error('兑换价格必须大于 0');
        }
        if ($data['gprice'] <= 0) {
            $data['gprice'] = $data['goldprice'];
        }

        // 图片上传（可选）
        if (!empty($_FILES['gpic']['tmp_name'])) {
            $data['gpic'] = $this->_upload();
        }

        $model = M('goods');
        if ($gid) {
            $model->where(array('gid' => $gid))->save($data);
            write_log(session('adminusername'), 'admin', '编辑商品#' . $gid . ' ' . $data['gname']);
            $this->success('保存成功', U(GROUP_NAME . '/Goods/index'));
        } else {
            $max = $model->max('gnum');
            $data['gnum'] = $max ? $max + 1 : 1001;
            $data['username'] = session('adminusername');
            $data['gclassification'] = 1;
            $data['gissuetime'] = time();
            $data['gdowntime'] = time();
            $data['gsellnums'] = 0;
            $data['gattribute'] = '';
            $data['bid'] = 1;
            if (!isset($data['gpic'])) {
                $data['gpic'] = '';
            }
            $model->add($data);
            write_log(session('adminusername'), 'admin', '新增商品 ' . $data['gname']);
            $this->success('添加成功', U(GROUP_NAME . '/Goods/index'));
        }
    }

    /** 删除商品 */
    public function del() {
        $gid = intval($_GET['gid']);
        M('goods')->where(array('gid' => $gid))->delete();
        write_log(session('adminusername'), 'admin', '删除商品#' . $gid);
        $this->success('删除成功');
    }

    /** 上架/下架切换 */
    public function toggle() {
        $gid = intval($_GET['gid']);
        $vo = M('goods')->where(array('gid' => $gid))->find();
        if (!$vo) {
            $this->error('商品不存在');
        }
        $new = $vo['issale'] ? 0 : 1;
        M('goods')->where(array('gid' => $gid))->save(array('issale' => $new));
        write_log(session('adminusername'), 'admin', ($new ? '上架' : '下架') . '商品#' . $gid);
        $this->success($new ? '已上架' : '已下架');
    }

    /** 图片上传，返回文件名 */
    private function _upload() {
        import('ORG.Net.UploadFile');
        $upload = new UploadFile();
        $upload->maxSize = 2000000;
        $upload->allowExts = array('jpg', 'gif', 'png', 'jpeg');
        $upload->savePath = './Public/Goodsuploads/';
        if (!$upload->upload()) {
            $this->error('图片上传失败：' . $upload->getErrorMsg());
        }
        $info = $upload->getUploadFileInfo();
        if (!$info) {
            $this->error('图片上传失败');
        }
        return $info[0]['savename'];
    }
}
?>
