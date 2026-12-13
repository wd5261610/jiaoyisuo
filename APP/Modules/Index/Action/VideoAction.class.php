<?php
/**
 * 前台直播课堂
 */
class VideoAction extends CommonAction {

    /** 视频列表 */
    public function index() {
        $list = M('video')->where(array('status' => 1))->order('sort asc,id desc')->select();
        $this->assign('list', $list);
        $this->display();
    }

    /** 视频详情 */
    public function detail() {
        $id = intval($_GET['id']);
        $video = M('video')->where(array('id' => $id, 'status' => 1))->find();
        if (!$video) {
            $this->error('视频不存在或已下架');
        }
        M('video')->where(array('id' => $id))->setInc('views');
        $player = $this->_player($video['url']);
        $more = M('video')->where(array('status' => 1, 'id' => array('neq' => $id)))
            ->order('sort asc,id desc')->limit(6)->select();
        $this->assign('video', $video);
        $this->assign('player', $player);
        $this->assign('more', $more);
        $this->display();
    }

    /** 根据链接生成播放方式 */
    private function _player($url) {
        $url = trim($url);
        // 直链视频
        if (preg_match('/\.(mp4|m3u8)(\?|$)/i', $url)) {
            return array('type' => 'video', 'src' => $url);
        }
        // B 站
        if (preg_match('/BV([0-9A-Za-z]{10})/', $url, $m)) {
            return array('type' => 'iframe', 'src' => '//player.bilibili.com/player.html?bvid=BV' . $m[1] . '&high_quality=1&autoplay=0');
        }
        // YouTube
        if (preg_match('#(?:youtu\.be/|v=)([A-Za-z0-9_-]{6,})#', $url, $m)) {
            return array('type' => 'iframe', 'src' => '//www.youtube.com/embed/' . $m[1]);
        }
        // 其他按 iframe 嵌入
        return array('type' => 'iframe', 'src' => $url);
    }
}
?>
