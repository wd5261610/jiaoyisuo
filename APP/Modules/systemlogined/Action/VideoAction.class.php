<?php
/**
 * 直播课堂视频管理
 */
class VideoAction extends CommonAction {

    /** 视频列表 */
    public function index() {
        import('ORG.Util.Page');
        $count = M('video')->count();
        $p = new Page($count, 20);
        $list = M('video')->order('sort asc,id desc')->limit($p->firstRow . ',' . $p->listRows)->select();
        $this->assign('list', $list);
        $this->assign('page', $p->show());
        $this->display();
    }

    /** 新增/编辑 */
    public function form() {
        $id = intval($_GET['id']);
        if ($id) {
            $vo = M('video')->where(array('id' => $id))->find();
            if (!$vo) {
                $this->error('视频不存在');
            }
            $this->assign('vo', $vo);
        }
        $this->display();
    }

    /** 保存 */
    public function save() {
        $id = intval($_POST['id']);
        $data = array(
            'title'  => trim($_POST['title']),
            'url'    => trim($_POST['url']),
            'intro'  => trim($_POST['intro']),
            'status' => intval($_POST['status']),
            'sort'   => intval($_POST['sort']),
        );
        if ($data['title'] === '') {
            $this->error('视频标题不能为空');
        }
        if ($data['url'] === '') {
            $this->error('视频链接不能为空');
        }
        if ($_FILES['cover']['name']) {
            $data['cover'] = $this->_upload();
        }
        $model = M('video');
        if ($id) {
            $model->where(array('id' => $id))->save($data);
            write_log(session('adminusername'), 'admin', '编辑直播课堂#' . $id . ' ' . $data['title']);
            $this->success('保存成功', U(GROUP_NAME . '/Video/index'));
        } else {
            $data['addtime'] = time();
            $data['views'] = 0;
            $model->add($data);
            write_log(session('adminusername'), 'admin', '新增直播课堂 ' . $data['title']);
            $this->success('添加成功', U(GROUP_NAME . '/Video/index'));
        }
    }

    /** 上下架 */
    public function toggle() {
        $id = intval($_GET['id']);
        $vo = M('video')->where(array('id' => $id))->find();
        if (!$vo) {
            $this->error('视频不存在');
        }
        $st = intval($vo['status']) == 1 ? 0 : 1;
        M('video')->where(array('id' => $id))->save(array('status' => $st));
        write_log(session('adminusername'), 'admin', ($st ? '上架' : '下架') . '直播课堂#' . $id);
        $this->success($st ? '已上架' : '已下架');
    }

    /** 删除 */
    public function del() {
        $id = intval($_GET['id']);
        M('video')->where(array('id' => $id))->delete();
        write_log(session('adminusername'), 'admin', '删除直播课堂#' . $id);
        $this->success('删除成功');
    }

    /** 封面上传 */
    private function _upload() {
        import('ORG.Net.UploadFile');
        $upload = new UploadFile();
        $upload->maxSize = 3000000;
        $upload->allowExts = array('jpg', 'jpeg', 'png', 'gif');
        $upload->savePath = './Public/Videouploads/';
        if (!$upload->upload()) {
            $this->error('封面上传失败：' . $upload->getErrorMsg());
        }
        $info = $upload->getUploadFileInfo();
        return $info[0]['savename'];
    }
}
?>
