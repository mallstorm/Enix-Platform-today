<?php
namespace Enix\Services;

use Enix\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/** Enix Platform 2.1.0 online-school domain service. */
final class EduAcademyService
{
    private DatabaseInterface $db;
    public function __construct(DatabaseInterface $db){$this->db=$db;}

    /** @return array<string,mixed> */
    public function dashboard(): array
    {
        return [
            'edu_courses'=>$this->decorateCourses($this->safeFindAll('edu_courses',[],['order'=>'position ASC, id DESC'])),
            'edu_lessons'=>$this->decorateLessons($this->safeFindAll('edu_lessons',[],['order'=>'course_id ASC, position ASC, id ASC'])),
            'edu_students'=>$this->safeFindAll('edu_students',[],['order'=>'id DESC']),
            'edu_enrollments'=>$this->decorateEnrollments($this->safeFindAll('edu_enrollments',[],['order'=>'id DESC'])),
            'edu_quizzes'=>$this->decorateQuizzes($this->safeFindAll('edu_quizzes',[],['order'=>'id DESC'])),
            'edu_questions'=>$this->safeFindAll('edu_quiz_questions',[],['order'=>'quiz_id ASC, position ASC, id ASC']),
            'edu_attempts'=>$this->safeFindAll('edu_quiz_attempts',[],['order'=>'id DESC','limit'=>100]),
            'edu_certificates'=>$this->decorateCertificates($this->safeFindAll('edu_certificates',[],['order'=>'id DESC'])),
            'edu_public_catalog_url'=>'/academy',
        ];
    }

    /** @param array<string,mixed> $input */
    public function createCourse(array $input): int
    {
        $now=$this->now();$id=(int)($input['id']??0);$title=$this->required($input['title']??'','Название курса');$slug=$this->uniqueSlug('edu_courses',(string)($input['slug']??$title),$id);
        $data=['slug'=>$slug,'title'=>$title,'short_description'=>trim((string)($input['short_description']??'')),'description'=>trim((string)($input['description']??'')),'level'=>$this->enum((string)($input['level']??'beginner'),['beginner','intermediate','advanced','all_levels'],'beginner'),'image_url'=>$this->safeUrl((string)($input['image_url']??''),'Ссылка на обложку'),'duration_minutes'=>max(0,(int)($input['duration_minutes']??0)),'position'=>(int)($input['position']??100),'visibility'=>$this->enum((string)($input['visibility']??'public'),['public','unlisted','private'],'public'),'status'=>$this->enum((string)($input['status']??'draft'),['draft','published','archived'],'draft'),'updated_at'=>$now];
        if($id>0&&$this->safeFindOne('edu_courses',['id'=>$id])){$this->db->update('edu_courses',$data,['id'=>$id]);return $id;}$data['created_at']=$now;return $this->db->insert('edu_courses',$data);
    }

    /** @param array<string,mixed> $input */
    public function createLesson(array $input): int
    {
        $courseId=(int)($input['course_id']??0);$this->requireCourse($courseId);$now=$this->now();$id=(int)($input['id']??0);$title=$this->required($input['title']??'','Название урока');$slug=$this->uniqueLessonSlug($courseId,(string)($input['slug']??$title),$id);
        $data=['course_id'=>$courseId,'slug'=>$slug,'title'=>$title,'summary'=>trim((string)($input['summary']??'')),'content'=>trim((string)($input['content']??'')),'video_url'=>$this->safeUrl((string)($input['video_url']??''),'Ссылка на видео'),'duration_minutes'=>max(0,(int)($input['duration_minutes']??0)),'position'=>(int)($input['position']??100),'is_preview'=>!empty($input['is_preview'])?1:0,'status'=>$this->enum((string)($input['status']??'draft'),['draft','published','archived'],'draft'),'updated_at'=>$now];
        if($id>0&&$this->safeFindOne('edu_lessons',['id'=>$id])){$this->db->update('edu_lessons',$data,['id'=>$id]);return $id;}$data['created_at']=$now;return $this->db->insert('edu_lessons',$data);
    }

    /** @param array<string,mixed> $input */
    public function createStudent(array $input): int
    {
        $now=$this->now();$id=(int)($input['id']??0);$email=strtolower(trim((string)($input['email']??'')));if(!filter_var($email,FILTER_VALIDATE_EMAIL)){throw new RuntimeException('Укажите корректный email ученика.');}$data=['display_name'=>$this->required($input['display_name']??'','Имя ученика'),'email'=>$email,'status'=>$this->enum((string)($input['status']??'active'),['active','paused','archived'],'active'),'updated_at'=>$now];
        $existing=$this->safeFindOne('edu_students',['email'=>$email]);if($existing&&(int)($existing['id']??0)!==$id){throw new RuntimeException('Ученик с таким email уже существует.');}if($id>0&&$this->safeFindOne('edu_students',['id'=>$id])){$this->db->update('edu_students',$data,['id'=>$id]);return $id;}$data['created_at']=$now;return $this->db->insert('edu_students',$data);
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function enrollStudent(array $input): array
    {
        $courseId=(int)($input['course_id']??0);$studentId=(int)($input['student_id']??0);$this->requireCourse($courseId);$this->requireStudent($studentId);$token=bin2hex(random_bytes(32));$hash=hash('sha256',$token);$now=$this->now();$old=$this->safeFindOne('edu_enrollments',['course_id'=>$courseId,'student_id'=>$studentId]);$data=['access_token_hash'=>$hash,'status'=>'active','last_activity_at'=>$now,'updated_at'=>$now];
        if($old){$id=(int)$old['id'];$this->db->update('edu_enrollments',$data,['id'=>$id]);}
        else{$data+=['course_id'=>$courseId,'student_id'=>$studentId,'progress_percent'=>0,'enrolled_at'=>$now,'completed_at'=>null,'created_at'=>$now];$id=$this->db->insert('edu_enrollments',$data);}
        return ['enrollment_id'=>$id,'access_token'=>$token,'student_portal_url'=>'/academy/student/'.$token];
    }

    /** @param array<string,mixed> $input */
    public function createQuiz(array $input): int
    {
        $lessonId=(int)($input['lesson_id']??0);$this->requireLesson($lessonId);$now=$this->now();return $this->db->insert('edu_quizzes',['lesson_id'=>$lessonId,'title'=>$this->required($input['title']??'','Название теста'),'passing_score'=>min(100,max(0,(float)($input['passing_score']??70))),'status'=>$this->enum((string)($input['status']??'active'),['active','draft','archived'],'active'),'created_at'=>$now,'updated_at'=>$now]);
    }

    /** @param array<string,mixed> $input */
    public function createQuestion(array $input): int
    {
        $quizId=(int)($input['quiz_id']??0);$this->requireQuiz($quizId);$options=array_values(array_filter(array_map('trim',preg_split('/\r?\n/',(string)($input['options_text']??''))?:[]),static fn(string $v):bool=>$v!==''));if(count($options)<2){throw new RuntimeException('Добавьте минимум два варианта ответа, каждый с новой строки.');}$correct=(int)($input['correct_option_index']??0);if(!array_key_exists($correct,$options)){throw new RuntimeException('Индекс правильного ответа выходит за границы списка.');}$now=$this->now();return $this->db->insert('edu_quiz_questions',['quiz_id'=>$quizId,'question_text'=>$this->required($input['question_text']??'','Текст вопроса'),'options_json'=>json_encode($options,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'correct_option_index'=>$correct,'explanation'=>trim((string)($input['explanation']??'')),'position'=>(int)($input['position']??100),'created_at'=>$now,'updated_at'=>$now]);
    }

    /** @return array<string,mixed> */
    public function markLessonCompleteByToken(string $token,int $lessonId): array
    {
        $enrollment=$this->enrollmentByToken($token);$lesson=$this->requireLesson($lessonId);if((string)($lesson['status']??'')!=='published'){throw new RuntimeException('Урок пока недоступен ученику.');}if((int)$lesson['course_id']!==(int)$enrollment['course_id']){throw new RuntimeException('Урок не принадлежит курсу ученика.');}$now=$this->now();$old=$this->safeFindOne('edu_lesson_progress',['enrollment_id'=>(int)$enrollment['id'],'lesson_id'=>$lessonId]);$data=['status'=>'completed','completed_at'=>$now,'updated_at'=>$now];if($old){$this->db->update('edu_lesson_progress',$data,['id'=>(int)$old['id']]);}else{$data+=['enrollment_id'=>(int)$enrollment['id'],'lesson_id'=>$lessonId,'created_at'=>$now];$this->db->insert('edu_lesson_progress',$data);}return $this->refreshEnrollmentProgress((int)$enrollment['id']);
    }

    /** @param array<int|string,mixed> $answers @return array<string,mixed> */
    public function submitQuizByToken(string $token,int $quizId,array $answers): array
    {
        $enrollment=$this->enrollmentByToken($token);$quiz=$this->requireQuiz($quizId);if((string)($quiz['status']??'')!=='active'){throw new RuntimeException('Тест пока недоступен ученику.');}$lesson=$this->requireLesson((int)$quiz['lesson_id']);if((string)($lesson['status']??'')!=='published'){throw new RuntimeException('Урок пока недоступен ученику.');}if((int)$lesson['course_id']!==(int)$enrollment['course_id']){throw new RuntimeException('Тест не принадлежит курсу ученика.');}$questions=$this->safeFindAll('edu_quiz_questions',['quiz_id'=>$quizId],['order'=>'position ASC, id ASC']);if(!$questions){throw new RuntimeException('В тесте пока нет вопросов.');}$correct=0;$stored=[];foreach($questions as $question){$id=(int)$question['id'];$answer=(int)($answers[$id]??-1);$stored[(string)$id]=$answer;if($answer===(int)($question['correct_option_index']??-2)){$correct++;}}$score=round($correct/count($questions)*100,2);$passed=$score>=(float)($quiz['passing_score']??70);$now=$this->now();$attemptId=$this->db->insert('edu_quiz_attempts',['quiz_id'=>$quizId,'enrollment_id'=>(int)$enrollment['id'],'score_percent'=>$score,'passed'=>$passed?1:0,'answers_json'=>json_encode($stored,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'submitted_at'=>$now,'created_at'=>$now]);if($passed){$this->markLessonCompleteByToken($token,(int)$lesson['id']);}return ['attempt_id'=>$attemptId,'score_percent'=>$score,'passed'=>$passed,'passing_score'=>(float)($quiz['passing_score']??70)];
    }

    /** @return array<string,mixed> */
    public function issueCertificate(int $enrollmentId,bool $override=false): array
    {
        $enrollment=$this->requireEnrollment($enrollmentId);if((string)($enrollment['status']??'')!=='active'){throw new RuntimeException('Сертификат можно выдать только по активному зачислению.');}$this->refreshEnrollmentProgress($enrollmentId);$enrollment=$this->requireEnrollment($enrollmentId);if((float)($enrollment['progress_percent']??0)<100&&!$override){throw new RuntimeException('Сертификат выдаётся после завершения курса на 100%.');}$old=$this->safeFindOne('edu_certificates',['enrollment_id'=>$enrollmentId,'status'=>'active']);if($old){return $old;}$now=$this->now();do{$code='EDU-'.strtoupper(bin2hex(random_bytes(6)));}while($this->safeFindOne('edu_certificates',['certificate_code'=>$code]));$id=$this->db->insert('edu_certificates',['enrollment_id'=>$enrollmentId,'certificate_code'=>$code,'status'=>'active','issued_at'=>$now,'revoked_at'=>null,'created_at'=>$now,'updated_at'=>$now]);return (array)$this->safeFindOne('edu_certificates',['id'=>$id]);
    }
    public function revokeCertificate(int $id): void { $row=$this->safeFindOne('edu_certificates',['id'=>$id]);if(!$row){throw new RuntimeException('Сертификат не найден.');}$now=$this->now();$this->db->update('edu_certificates',['status'=>'revoked','revoked_at'=>$now,'updated_at'=>$now],['id'=>$id]); }

    /** @return array<int,array<string,mixed>> */
    public function publicCatalog(): array { return $this->decorateCourses($this->safeFindAll('edu_courses',['status'=>'published','visibility'=>'public'],['order'=>'position ASC, id DESC']),true); }
    /** @return array<string,mixed>|null */
    public function publicCourseBySlug(string $slug): ?array { $row=$this->safeFindOne('edu_courses',['slug'=>$this->slug($slug),'status'=>'published']);if(!$row||!in_array((string)($row['visibility']??''),['public','unlisted'],true)){return null;}$course=$this->decorateCourse($row,true);$course['lessons']=$this->decorateLessons($this->safeFindAll('edu_lessons',['course_id'=>(int)$row['id'],'status'=>'published'],['order'=>'position ASC, id ASC']),true);return $course; }
    /** @return array<string,mixed> */
    public function studentPortalByToken(string $token): array
    {
        $enrollment=$this->enrollmentByToken($token);$student=$this->requireStudent((int)$enrollment['student_id']);if((string)($student['status']??'')!=='active'){throw new RuntimeException('Доступ ученика приостановлен.');}$course=$this->requireCourse((int)$enrollment['course_id']);$lessons=$this->decorateLessons($this->safeFindAll('edu_lessons',['course_id'=>(int)$course['id'],'status'=>'published'],['order'=>'position ASC, id ASC']));$progress=[];foreach($this->safeFindAll('edu_lesson_progress',['enrollment_id'=>(int)$enrollment['id']]) as $row){$progress[(int)$row['lesson_id']]=(string)($row['status']??'');}$quizzes=[];foreach($this->safeFindAll('edu_quizzes',['status'=>'active']) as $quiz){$lesson=$this->safeFindOne('edu_lessons',['id'=>(int)($quiz['lesson_id']??0),'course_id'=>(int)$course['id']]);if(!$lesson){continue;}$questions=[];foreach($this->safeFindAll('edu_quiz_questions',['quiz_id'=>(int)$quiz['id']],['order'=>'position ASC, id ASC']) as $question){$questions[]=['id'=>(int)$question['id'],'question_text'=>(string)$question['question_text'],'options'=>$this->decodeOptions((string)$question['options_json']),'position'=>(int)($question['position']??100)];}$quizzes[(int)$quiz['lesson_id']][]=['id'=>(int)$quiz['id'],'title'=>(string)$quiz['title'],'passing_score'=>(float)$quiz['passing_score'],'questions'=>$questions];}$safeStudent=['id'=>(int)$student['id'],'display_name'=>(string)$student['display_name']];unset($enrollment['access_token_hash']);return ['student'=>$safeStudent,'course'=>$course,'enrollment'=>$enrollment,'lessons'=>$lessons,'progress'=>$progress,'quizzes'=>$quizzes,'certificates'=>$this->safeFindAll('edu_certificates',['enrollment_id'=>(int)$enrollment['id'],'status'=>'active'],['order'=>'id DESC'])];
    }
    /** @return array<string,mixed>|null */
    public function publicCertificate(string $code): ?array { $row=$this->safeFindOne('edu_certificates',['certificate_code'=>strtoupper(trim($code))]);if(!$row){return null;}$enrollment=$this->safeFindOne('edu_enrollments',['id'=>(int)$row['enrollment_id']]);$student=$enrollment?$this->safeFindOne('edu_students',['id'=>(int)$enrollment['student_id']]):null;$course=$enrollment?$this->safeFindOne('edu_courses',['id'=>(int)$enrollment['course_id']]):null;return ['certificate_code'=>(string)$row['certificate_code'],'status'=>(string)$row['status'],'issued_at'=>(string)$row['issued_at'],'revoked_at'=>$row['revoked_at']??null,'student_name'=>(string)($student['display_name']??''),'course_title'=>(string)($course['title']??'')]; }

    /** @return array<string,mixed> */
    public function seedDemo(): array
    {
        $course=$this->safeFindOne('edu_courses',['slug'=>'web-start-demo']);$courseId=(int)($course['id']??0);if($courseId<=0){$courseId=$this->createCourse(['title'=>'Веб-разработка с нуля','slug'=>'web-start-demo','short_description'=>'Демонстрационный курс онлайн-школы.','description'=>'Три урока, тест и сертификат после завершения.','level'=>'beginner','duration_minutes'=>95,'visibility'=>'public','status'=>'published']);}
        $lessonIds=[];foreach([['HTML: структура страницы',1,25],['CSS: первые стили',2,30],['Итоговый мини-проект',3,40]] as [$title,$position,$minutes]){$slug=$this->slug($title);$lesson=$this->safeFindOne('edu_lessons',['course_id'=>$courseId,'slug'=>$slug]);$lessonIds[]=(int)($lesson['id']??$this->createLesson(['course_id'=>$courseId,'title'=>$title,'slug'=>$slug,'summary'=>'Демонстрационный урок курса.','content'=>'Учебный материал урока «'.$title.'».','duration_minutes'=>$minutes,'position'=>$position,'is_preview'=>$position===1?1:0,'status'=>'published']));}
        $student=$this->safeFindOne('edu_students',['email'=>'demo.student@example.test']);$studentId=(int)($student['id']??0);if($studentId<=0){$studentId=$this->createStudent(['display_name'=>'Демо Ученик','email'=>'demo.student@example.test']);}$access=$this->enrollStudent(['course_id'=>$courseId,'student_id'=>$studentId]);$quiz=$this->safeFindOne('edu_quizzes',['lesson_id'=>$lessonIds[1]]);$quizId=(int)($quiz['id']??0);if($quizId<=0){$quizId=$this->createQuiz(['lesson_id'=>$lessonIds[1],'title'=>'Проверка основ CSS','passing_score'=>70]);$this->createQuestion(['quiz_id'=>$quizId,'question_text'=>'Какое свойство меняет цвет текста?','options_text'=>"color\nbackground\nmargin",'correct_option_index'=>0]);}
        $this->markLessonCompleteByToken((string)$access['access_token'],$lessonIds[0]);return ['course_id'=>$courseId,'student_id'=>$studentId,'enrollment_id'=>(int)$access['enrollment_id'],'access_token'=>(string)$access['access_token'],'student_portal_url'=>(string)$access['student_portal_url']];
    }

    /** @return array<string,mixed> */
    private function refreshEnrollmentProgress(int $id): array { $enrollment=$this->requireEnrollment($id);$lessons=$this->safeFindAll('edu_lessons',['course_id'=>(int)$enrollment['course_id'],'status'=>'published']);$completed=$this->safeFindAll('edu_lesson_progress',['enrollment_id'=>$id,'status'=>'completed']);$progress=count($lessons)?round(min(count($lessons),count($completed))/count($lessons)*100,2):0;$now=$this->now();$data=['progress_percent'=>$progress,'last_activity_at'=>$now,'updated_at'=>$now,'completed_at'=>$progress>=100?$now:null];$this->db->update('edu_enrollments',$data,['id'=>$id]);return (array)$this->safeFindOne('edu_enrollments',['id'=>$id]); }
    /** @return array<string,mixed> */
    private function enrollmentByToken(string $token): array { if(!preg_match('/^[a-f0-9]{64}$/',$token)){throw new RuntimeException('Недействительная ссылка ученика.');}$row=$this->safeFindOne('edu_enrollments',['access_token_hash'=>hash('sha256',$token),'status'=>'active']);if(!$row){throw new RuntimeException('Ссылка ученика не найдена или отозвана.');}return $row; }
    /** @param array<int,array<string,mixed>> $rows @return array<int,array<string,mixed>> */
    private function decorateCourses(array $rows,bool $public=false): array { return array_map(fn(array $r):array=>$this->decorateCourse($r,$public),$rows); }
    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function decorateCourse(array $row,bool $public=false): array { $id=(int)($row['id']??0);$row['lessons_count']=$this->safeCount('edu_lessons',['course_id'=>$id,'status'=>'published']);$row['students_count']=$this->safeCount('edu_enrollments',['course_id'=>$id,'status'=>'active']);if($public){unset($row['created_at'],$row['updated_at']);}return $row; }
    /** @param array<int,array<string,mixed>> $rows @return array<int,array<string,mixed>> */
    private function decorateLessons(array $rows,bool $public=false): array { foreach($rows as &$row){$row['course']=$this->safeFindOne('edu_courses',['id'=>(int)($row['course_id']??0)]);$row['quizzes_count']=$this->safeCount('edu_quizzes',['lesson_id'=>(int)($row['id']??0),'status'=>'active']);if($public){unset($row['content'],$row['created_at'],$row['updated_at']);}}unset($row);return $rows; }
    /** @param array<int,array<string,mixed>> $rows @return array<int,array<string,mixed>> */
    private function decorateEnrollments(array $rows): array { foreach($rows as &$row){unset($row['access_token_hash']);$row['student']=$this->safeFindOne('edu_students',['id'=>(int)($row['student_id']??0)]);$row['course']=$this->safeFindOne('edu_courses',['id'=>(int)($row['course_id']??0)]);}unset($row);return $rows; }
    /** @param array<int,array<string,mixed>> $rows @return array<int,array<string,mixed>> */
    private function decorateQuizzes(array $rows): array { foreach($rows as &$row){$row['lesson']=$this->safeFindOne('edu_lessons',['id'=>(int)($row['lesson_id']??0)]);$row['questions_count']=$this->safeCount('edu_quiz_questions',['quiz_id'=>(int)($row['id']??0)]);}unset($row);return $rows; }
    /** @param array<int,array<string,mixed>> $rows @return array<int,array<string,mixed>> */
    private function decorateCertificates(array $rows): array { foreach($rows as &$row){$enrollment=$this->safeFindOne('edu_enrollments',['id'=>(int)($row['enrollment_id']??0)]);$row['enrollment']=$enrollment;$row['student']=$enrollment?$this->safeFindOne('edu_students',['id'=>(int)$enrollment['student_id']]):null;$row['course']=$enrollment?$this->safeFindOne('edu_courses',['id'=>(int)$enrollment['course_id']]):null;}unset($row);return $rows; }
    /** @return array<int,string> */ private function decodeOptions(string $json): array { $rows=json_decode($json,true);return is_array($rows)?array_values(array_map('strval',$rows)):[]; }
    /** @return array<string,mixed> */ private function requireCourse(int $id): array { $r=$this->safeFindOne('edu_courses',['id'=>$id]);if(!$r){throw new RuntimeException('Курс не найден.');}return $r; }
    /** @return array<string,mixed> */ private function requireLesson(int $id): array { $r=$this->safeFindOne('edu_lessons',['id'=>$id]);if(!$r){throw new RuntimeException('Урок не найден.');}return $r; }
    /** @return array<string,mixed> */ private function requireStudent(int $id): array { $r=$this->safeFindOne('edu_students',['id'=>$id]);if(!$r){throw new RuntimeException('Ученик не найден.');}return $r; }
    /** @return array<string,mixed> */ private function requireEnrollment(int $id): array { $r=$this->safeFindOne('edu_enrollments',['id'=>$id]);if(!$r){throw new RuntimeException('Зачисление не найдено.');}return $r; }
    /** @return array<string,mixed> */ private function requireQuiz(int $id): array { $r=$this->safeFindOne('edu_quizzes',['id'=>$id]);if(!$r){throw new RuntimeException('Тест не найден.');}return $r; }
    private function uniqueSlug(string $table,string $value,int $ignore=0): string { $base=$this->slug($value)?:'item';$slug=$base;$i=2;while(($r=$this->safeFindOne($table,['slug'=>$slug]))&&(int)($r['id']??0)!==$ignore){$slug=$base.'-'.$i++;}return $slug; }
    private function uniqueLessonSlug(int $courseId,string $value,int $ignore=0): string { $base=$this->slug($value)?:'lesson';$slug=$base;$i=2;while(($r=$this->safeFindOne('edu_lessons',['course_id'=>$courseId,'slug'=>$slug]))&&(int)($r['id']??0)!==$ignore){$slug=$base.'-'.$i++;}return $slug; }
    private function slug(string $v): string { $v=function_exists('mb_strtolower')?mb_strtolower(trim($v),'UTF-8'):strtolower(trim($v));$v=preg_replace('/[^a-z0-9а-яё_-]+/u','-',$v)??'';return trim($v,'-_'); }
    private function required(mixed $v,string $label): string { $v=trim((string)$v);if($v===''){throw new RuntimeException($label.' обязательно.');}return $v; }
    private function safeUrl(string $v,string $label): string { $v=trim($v);if($v!==''&&!preg_match('#^https?://#i',$v)){throw new RuntimeException($label.' должна начинаться с http:// или https://.');}return $v; }
    private function enum(string $v,array $allowed,string $fallback): string { return in_array($v,$allowed,true)?$v:$fallback; }
    private function now(): string { return date('Y-m-d H:i:s'); }
    private function safeCount(string $table,array $where=[]): int { try{return $this->db->count($table,$where);}catch(Throwable $e){return 0;} }
    /** @return array<int,array<string,mixed>> */ private function safeFindAll(string $table,array $where=[],array $options=[]): array { try{return $this->db->findAll($table,$where,$options);}catch(Throwable $e){return [];} }
    /** @return array<string,mixed>|null */ private function safeFindOne(string $table,array $where=[]): ?array { try{return $this->db->findOne($table,$where);}catch(Throwable $e){return null;} }
}
