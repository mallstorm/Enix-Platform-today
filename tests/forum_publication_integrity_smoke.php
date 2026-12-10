<?php
declare(strict_types=1);

define('ROOT_DIR', dirname(__DIR__));
define('CORE_DIR', ROOT_DIR . '/core');
define('DATA_DIR', sys_get_temp_dir() . '/enix_forum_' . bin2hex(random_bytes(6)));
require CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

use Enix\Database\SQLiteDatabase;
use Enix\Services\Forum as Forum;

function checkForum(bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
}
if (!SQLiteDatabase::isSupported()) { echo "SKIP: PDO SQLite unavailable\n"; exit; }
mkdir(DATA_DIR, 0700, true);
$db = new class(['driver'=>'sqlite','prefix'=>'enix_', 'sqlite_path'=>DATA_DIR.'/test.sqlite']) extends SQLiteDatabase {
    public bool $simulateUnavailableIndex = false;
    public function update(string $table, array $data, array $conditions): int
    {
        if ($this->simulateUnavailableIndex && $table==='forum_search_index') {
            throw new RuntimeException('Synthetic storage failure');
        }
        return parent::update($table,$data,$conditions);
    }
};
try {
    $db->connect();
    foreach (['forum_posts','forum_topics','forum_search_index','forum_reports','forum_attachments','forum_moderation_queue','forum_post_reactions','forum_notifications','forum_moderator_logs','forum_topic_subscriptions','forum_section_subscriptions','forum_user_state','forum_section_permissions','forum_group_memberships','forum_moderators'] as $table) {
        $db->replaceTable($table,[]);
    }
    $member = ['id'=>2,'group_id'=>4,'status'=>'active','name'=>'Читатель','username'=>'member'];
    $admin = ['id'=>1,'group_id'=>1,'status'=>'active','name'=>'Админ','username'=>'admin'];
    $db->replaceTable('users',[$admin,$member]);
    $public=['id'=>1,'slug'=>'garden','name'=>'Сад','status'=>'active','access_level'=>'public'];
    $second=['id'=>2,'slug'=>'greenhouse','name'=>'Теплица','status'=>'active','access_level'=>'public'];
    $db->replaceTable('forum_sections',[$public,$second]);
    $config=['forum_flood_seconds'=>0,'forum_require_moderation_topics'=>true];
    $permissions = new Forum\ForumPermissionService($db,$config);
    $topics = new Forum\ForumTopicService($db,new Forum\ForumStatsService($db),$config);
    $mod = new Forum\ForumModerationService($db);
    $search = new Forum\ForumSearchService($db,$permissions);

    $id=$topics->createTopic($public,$member,['title'=>'Диагностика теплицы','content'=>'Практическое описание теплицы.']);
    $row=$topics->getTopic($id);
    checkForum($id>0 && ($row['status'] ?? '')==='pending','Topic was not queued for moderation');
    $pending=$db->findOne('forum_moderation_queue',['topic_id'=>$id,'status'=>'pending']);
    checkForum(is_array($pending) && $mod->handleQueueItem((int)$pending['id'],$admin,'approved'),'Approval failed');
    $row=$permissions->publishedTopic($id,$member);
    checkForum((int)($row['user_id'] ?? 0)===2 && !empty($row['first_post_id']),'Topic lost author or first post');
    checkForum($db->findOne('forum_posts',['id'=>(int)$row['first_post_id'],'status'=>'published'])!==null,'Approval did not publish the first post');
    $reply=$topics->createReply($row,$admin,['content'=>'Ответ про теплицу.','reply_to_id'=>$row['first_post_id']]);
    checkForum($reply>0,'Normal reply failed');

    $db->simulateUnavailableIndex=true;
    checkForum(!$mod->moveTopic($id,2,$admin),'Interrupted move was reported as successful');
    $db->simulateUnavailableIndex=false;
    checkForum((int)$topics->getTopic($id)['section_id']===1 && (int)$topics->getPost($reply)['section_id']===1,'Interrupted move did not roll back topic and post');
    checkForum($mod->moveTopic($id,2,$admin),'Move failed');
    checkForum((int)$topics->getPost($reply)['section_id']===2 && (int)$db->findOne('forum_search_index',['topic_id'=>$id])['section_id']===2,'Move did not align posts and search index');
    $found=$search->search('Диагностика',$member,['section_id'=>2,'type'=>'topics']);
    checkForum((int)($found['items'][0]['topic_id'] ?? 0)===$id,'Moved topic is missing from its destination search');

    $sub = new Forum\ForumSubscriptionService($db,$config);
    checkForum($sub->toggleTopic($id,$member),'Subscription failed');
    $sub->notifyNewReply($permissions->publishedTopic($id,$admin),$reply,$admin);
    checkForum($sub->countUnreadNotifications($member)===1,'Member did not receive normal notification');
    checkForum(count($sub->listUserSubscriptions($member)['topics'])===1,'Visible topic subscription missing');

    $split=$mod->splitPostToTopic($reply,1,'Отдельный вопрос о теплице',$admin);
    checkForum($split>0 && (int)$topics->getPost($reply)['topic_id']===$split && empty($topics->getPost($reply)['reply_to_id']),'Split left a stale post link');
    checkForum((bool)$db->findOne('forum_search_index',['entity_type'=>'topic','entity_id'=>$split]),'Split topic was not indexed');
    checkForum($mod->mergeTopics($split,$id,$admin) && (int)$topics->getPost($reply)['topic_id']===$id,'Merge did not restore the reply to its target');
    checkForum($permissions->publishedTopic($split,$member)===null,'Merged source topic did not close');

    $draft=$topics->createTopic($public,$member,['title'=>'Черновик о саде','content'=>'Текст черновика.','save_draft'=>true]);
    checkForum($draft>0 && $topics->publishDraftTopic($draft,$member),'Could not publish a saved topic draft');
    $pending=$db->findOne('forum_moderation_queue',['topic_id'=>$draft,'status'=>'pending']);
    checkForum($permissions->publishedTopic($draft,$member)===null && $pending!==null,'Draft skipped editorial review');
    checkForum($mod->handleQueueItem((int)$pending['id'],$admin,'approved') && $permissions->publishedTopic($draft,$member)!==null,'Approved draft disappeared');
    foreach (['forum_attachments','legacy'] as $dir) { mkdir(DATA_DIR.'/'.$dir,0700,true); }
    file_put_contents(DATA_DIR.'/forum_attachments/sample.txt','ordinary fixture');
    checkForum(is_file((new Forum\ForumAttachmentService($db))->absolutePath(['stored_path'=>'data/forum_attachments/sample.txt'])),'Approved storage failed to resolve its normal file');
    echo "OK: create, approve, reply, rollback/move, search, notifications, split/merge, draft and private storage on SQLite\n";
} finally {
    $db->close();
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DATA_DIR, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir(DATA_DIR);
}
