<?php
/** ENIX CMS: AI Content Center production pipeline control and observability. */
$type=strtolower((string)$db->getType());
$sqlite=str_contains($type,'sqlite') || str_contains($type,'recovery');
$mysql=[
"CREATE TABLE IF NOT EXISTS {ai_content_project_controls} (
 project_id INT UNSIGNED PRIMARY KEY, cancel_requested TINYINT(1) NOT NULL DEFAULT 0, skip_stage VARCHAR(64) NULL, requested_by INT UNSIGNED NOT NULL DEFAULT 0, requested_at DATETIME NULL, updated_at DATETIME NOT NULL, INDEX idx_acc_control_cancel(cancel_requested)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
"CREATE TABLE IF NOT EXISTS {ai_content_job_runtime} (
 job_id BIGINT UNSIGNED PRIMARY KEY, project_id INT UNSIGNED NOT NULL, lock_token VARCHAR(64) NOT NULL, worker_id VARCHAR(191) NULL, stage VARCHAR(64) NULL, progress_percent INT UNSIGNED NOT NULL DEFAULT 0, message VARCHAR(1000) NULL, heartbeat_at DATETIME NOT NULL, started_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, INDEX idx_acc_runtime_project(project_id), INDEX idx_acc_runtime_heartbeat(heartbeat_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
"CREATE TABLE IF NOT EXISTS {ai_content_stage_runs} (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, project_id INT UNSIGNED NOT NULL, job_id BIGINT UNSIGNED NULL, stage VARCHAR(64) NOT NULL, run_no INT UNSIGNED NOT NULL DEFAULT 1, status VARCHAR(32) NOT NULL DEFAULT 'running', progress_percent INT UNSIGNED NOT NULL DEFAULT 0, message VARCHAR(1000) NULL, provider VARCHAR(64) NULL, model VARCHAR(191) NULL, started_at DATETIME NOT NULL, heartbeat_at DATETIME NOT NULL, finished_at DATETIME NULL, error_code VARCHAR(120) NULL, error_message LONGTEXT NULL, meta_json LONGTEXT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, INDEX idx_acc_stage_project(project_id,id), INDEX idx_acc_stage_job(job_id), INDEX idx_acc_stage_status(status), INDEX idx_acc_stage_heartbeat(heartbeat_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
];
$sqliteSql=[
"CREATE TABLE IF NOT EXISTS {ai_content_project_controls} (project_id INTEGER PRIMARY KEY, cancel_requested INTEGER NOT NULL DEFAULT 0, skip_stage TEXT, requested_by INTEGER NOT NULL DEFAULT 0, requested_at TEXT, updated_at TEXT NOT NULL)",
"CREATE TABLE IF NOT EXISTS {ai_content_job_runtime} (job_id INTEGER PRIMARY KEY, project_id INTEGER NOT NULL, lock_token TEXT NOT NULL, worker_id TEXT, stage TEXT, progress_percent INTEGER NOT NULL DEFAULT 0, message TEXT, heartbeat_at TEXT NOT NULL, started_at TEXT NOT NULL, updated_at TEXT NOT NULL)",
"CREATE TABLE IF NOT EXISTS {ai_content_stage_runs} (id INTEGER PRIMARY KEY AUTOINCREMENT, project_id INTEGER NOT NULL, job_id INTEGER, stage TEXT NOT NULL, run_no INTEGER NOT NULL DEFAULT 1, status TEXT NOT NULL DEFAULT 'running', progress_percent INTEGER NOT NULL DEFAULT 0, message TEXT, provider TEXT, model TEXT, started_at TEXT NOT NULL, heartbeat_at TEXT NOT NULL, finished_at TEXT, error_code TEXT, error_message TEXT, meta_json TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)",
"CREATE INDEX IF NOT EXISTS idx_acc_control_cancel ON {ai_content_project_controls}(cancel_requested)",
"CREATE INDEX IF NOT EXISTS idx_acc_runtime_project ON {ai_content_job_runtime}(project_id)",
"CREATE INDEX IF NOT EXISTS idx_acc_runtime_heartbeat ON {ai_content_job_runtime}(heartbeat_at)",
"CREATE INDEX IF NOT EXISTS idx_acc_stage_project ON {ai_content_stage_runs}(project_id,id)",
"CREATE INDEX IF NOT EXISTS idx_acc_stage_job ON {ai_content_stage_runs}(job_id)",
"CREATE INDEX IF NOT EXISTS idx_acc_stage_status ON {ai_content_stage_runs}(status)"
];
foreach ($sqlite ? $sqliteSql : $mysql as $statement) { $db->query($statement); }
return true;
