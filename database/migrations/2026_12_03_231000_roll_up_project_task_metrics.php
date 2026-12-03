<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // The backfill and trigger installation must see the same set of task writes.
        DB::statement('LOCK TABLE tasks IN SHARE ROW EXCLUSIVE MODE');
        DB::unprepared(<<<'SQL'
            CREATE TABLE project_task_buckets (
                project_id bigint NOT NULL REFERENCES projects (id) ON DELETE CASCADE,
                status varchar(12) NOT NULL CHECK (status IN ('TODO','IN_PROGRESS','IN_REVIEW','DONE')),
                due_day date NOT NULL,
                task_count bigint NOT NULL CHECK (task_count >= 0),
                PRIMARY KEY (project_id,status,due_day)
            );

            INSERT INTO project_task_buckets (project_id,status,due_day,task_count)
            SELECT project_id,status,coalesce(due_date, '-infinity'::date),count(*)
            FROM tasks WHERE archived_at IS NULL
            GROUP BY project_id,status,coalesce(due_date, '-infinity'::date);

            CREATE FUNCTION taskflow_refresh_task_bucket() RETURNS trigger
            LANGUAGE plpgsql AS $$
            DECLARE
                remaining bigint;
                day date;
            BEGIN
                IF TG_OP <> 'INSERT' THEN
                    IF OLD.archived_at IS NULL THEN
                        IF TG_OP = 'UPDATE' THEN
                            IF NEW.archived_at IS NULL AND NEW.project_id = OLD.project_id
                                AND NEW.status = OLD.status AND NEW.due_date IS NOT DISTINCT FROM OLD.due_date THEN
                                RETURN NULL;
                            END IF;
                        END IF;
                        day := coalesce(OLD.due_date, '-infinity'::date);
                        UPDATE project_task_buckets SET task_count = task_count - 1
                            WHERE project_id = OLD.project_id AND status = OLD.status AND due_day = day
                            RETURNING task_count INTO remaining;
                        IF NOT FOUND THEN
                            RAISE EXCEPTION 'TaskFlow task metrics bucket is missing';
                        END IF;
                        IF remaining = 0 THEN
                            DELETE FROM project_task_buckets
                                WHERE project_id = OLD.project_id AND status = OLD.status AND due_day = day;
                        END IF;
                    END IF;
                END IF;

                IF TG_OP <> 'DELETE' THEN
                    IF NEW.archived_at IS NULL THEN
                        INSERT INTO project_task_buckets (project_id,status,due_day,task_count)
                            VALUES (NEW.project_id,NEW.status,coalesce(NEW.due_date, '-infinity'::date),1)
                        ON CONFLICT (project_id,status,due_day) DO UPDATE
                            SET task_count = project_task_buckets.task_count + 1;
                    END IF;
                END IF;
                RETURN NULL;
            END;
            $$;

            CREATE TRIGGER taskflow_task_metrics
            AFTER INSERT OR DELETE OR UPDATE OF project_id,status,due_date,archived_at ON tasks
            FOR EACH ROW EXECUTE FUNCTION taskflow_refresh_task_bucket();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER taskflow_task_metrics ON tasks;
            DROP FUNCTION taskflow_refresh_task_bucket();
            DROP TABLE project_task_buckets;
            SQL);
    }
};
