-- SQLite schema generated from database/database.sqlite; schema only.
PRAGMA foreign_keys = OFF;
BEGIN TRANSACTION;

CREATE TABLE "audit_logs" ("id" integer primary key autoincrement not null, "user_id" integer, "shift_id" integer, "event" varchar not null, "description" varchar not null, "context" text, "ip_address" varchar, "created_at" datetime, "updated_at" datetime, foreign key("user_id") references "users"("id") on delete set null, foreign key("shift_id") references "shifts"("id") on delete set null);

CREATE TABLE "bookings" ("id" integer primary key autoincrement not null, "console_id" integer not null, "customer_name" varchar not null, "customer_phone" varchar not null, "start_time" datetime not null, "end_time" datetime not null, "status" varchar not null default ('PENDING'), "total_price" numeric not null default ('0'), "notes" text, "created_at" datetime, "updated_at" datetime, "confirmed_at" datetime, "confirmed_by" integer, "rental_session_id" integer, "public_token" varchar, "user_id" integer, foreign key("rental_session_id") references rental_sessions("id") on delete set null on update no action, foreign key("confirmed_by") references users("id") on delete set null on update no action, foreign key("console_id") references units("id") on delete cascade on update no action, foreign key("user_id") references "users"("id") on delete set null);

CREATE TABLE "cache" ("key" varchar not null, "value" text not null, "expiration" integer not null, primary key ("key"));

CREATE TABLE "cache_locks" ("key" varchar not null, "owner" varchar not null, "expiration" integer not null, primary key ("key"));

CREATE TABLE "failed_jobs" ("id" integer primary key autoincrement not null, "uuid" varchar not null, "connection" text not null, "queue" text not null, "payload" text not null, "exception" text not null, "failed_at" datetime not null default CURRENT_TIMESTAMP);

CREATE TABLE "job_batches" ("id" varchar not null, "name" varchar not null, "total_jobs" integer not null, "pending_jobs" integer not null, "failed_jobs" integer not null, "failed_job_ids" text not null, "options" text, "cancelled_at" integer, "created_at" integer not null, "finished_at" integer, primary key ("id"));

CREATE TABLE "jobs" ("id" integer primary key autoincrement not null, "queue" varchar not null, "payload" text not null, "attempts" integer not null, "reserved_at" integer, "available_at" integer not null, "created_at" integer not null);

CREATE TABLE "migrations" ("id" integer primary key autoincrement not null, "migration" varchar not null, "batch" integer not null);

CREATE TABLE "notifications" ("id" varchar not null, "type" varchar not null, "notifiable_type" varchar not null, "notifiable_id" integer not null, "data" text not null, "read_at" datetime, "created_at" datetime, "updated_at" datetime, primary key ("id"));

CREATE TABLE "order_items" ("id" integer primary key autoincrement not null, "order_id" integer not null, "product_id" integer not null, "qty" integer not null, "price" numeric not null, "subtotal" numeric not null, "created_at" datetime, "updated_at" datetime, "notes" varchar, foreign key("order_id") references "orders"("id") on delete cascade, foreign key("product_id") references "products"("id") on delete restrict);

CREATE TABLE "orders" ("id" integer primary key autoincrement not null, "code" varchar not null, "token" varchar not null, "unit_id" integer, "booking_id" integer, "shift_id" integer, "user_id" integer, "customer_name" varchar not null, "customer_phone" varchar not null, "status" varchar check ("status" in ('PENDING', 'PLACED', 'PREPARING', 'SERVED', 'COMPLETED', 'CANCELLED')) not null default 'PENDING', "total_price" numeric not null default ('0'), "payment_method" varchar, "notes" text, "placed_at" datetime, "settled_at" datetime, "created_at" datetime, "updated_at" datetime, "rental_session_id" integer, foreign key("rental_session_id") references rental_sessions("id") on delete set null on update no action, foreign key("unit_id") references units("id") on delete set null on update no action, foreign key("booking_id") references bookings("id") on delete set null on update no action, foreign key("shift_id") references shifts("id") on delete set null on update no action, foreign key("user_id") references users("id") on delete set null on update no action);

CREATE TABLE "password_reset_tokens" ("email" varchar not null, "token" varchar not null, "created_at" datetime, primary key ("email"));

CREATE TABLE "products" ("id" integer primary key autoincrement not null, "name" varchar not null, "category" varchar check ("category" in ('SNACK', 'DRINK', 'EXTRA', 'INDOMIE_GORENG', 'INDOMIE_JUMBO', 'INDOMIE_REBUS', 'SUKSES_GORENG', 'TOPING', 'GOOD_DAY', 'COFFEE', 'TEA', 'SWEET_DRINKS')) not null default 'SNACK', "price" numeric not null, "stock" integer not null default ('0'), "low_stock_threshold" integer not null default ('5'), "is_active" tinyint(1) not null default ('1'), "created_at" datetime, "updated_at" datetime, "barcode" varchar);

CREATE TABLE "rate_packages" ("id" integer primary key autoincrement not null, "name" varchar not null, "unit_type" varchar, "duration_minutes" integer not null, "price" numeric not null, "is_active" tinyint(1) not null default '1', "sort_order" integer not null default '0', "description" text, "created_at" datetime, "updated_at" datetime);

CREATE TABLE "rental_requests" ("id" integer primary key autoincrement not null, "rental_request_code" varchar not null, "customer_name" varchar not null, "customer_phone" varchar not null, "customer_whatsapp" varchar, "unit_id" integer not null, "start_time" datetime not null, "end_time" datetime not null, "duration_minutes" integer not null, "package_id" integer, "package_name" varchar, "hourly_rate" numeric not null default '0', "total_price" numeric not null default '0', "status" varchar not null, "notes" text, "confirmed_by" integer, "confirmed_at" datetime, "rental_session_id" integer, "user_id" integer, "created_at" datetime, "updated_at" datetime, foreign key("unit_id") references "units"("id"), foreign key("package_id") references "rate_packages"("id") on delete set null, foreign key("confirmed_by") references "users"("id") on delete set null, foreign key("rental_session_id") references "rental_sessions"("id") on delete set null, foreign key("user_id") references "users"("id") on delete set null);

CREATE TABLE "rental_sessions" ("id" integer primary key autoincrement not null, "unit_id" integer not null, "shift_id" integer, "user_id" integer not null, "start_time" datetime not null, "end_time" datetime, "duration_minutes" integer not null default '0', "planned_minutes" integer not null default '0', "is_free_play" tinyint(1) not null default '0', "package_name" varchar, "rental_fee" numeric not null default '0', "status" varchar check ("status" in ('RUNNING', 'COMPLETED', 'CANCELLED')) not null default 'RUNNING', "payment_method" varchar check ("payment_method" in ('CASH', 'QRIS')), "extra_minutes" integer not null default '0', "extra_charges_total" integer not null default '0', "time_up_notified_at" datetime, "note" text, "created_at" datetime, "updated_at" datetime, foreign key("unit_id") references "units"("id") on delete cascade, foreign key("shift_id") references "shifts"("id") on delete set null, foreign key("user_id") references "users"("id") on delete cascade);

CREATE TABLE "session_items" ("id" integer primary key autoincrement not null, "rental_session_id" integer not null, "product_id" integer not null, "qty" integer not null, "price" numeric not null, "subtotal" numeric not null, "created_at" datetime, "updated_at" datetime, foreign key("rental_session_id") references "rental_sessions"("id") on delete cascade, foreign key("product_id") references "products"("id") on delete restrict);

CREATE TABLE "sessions" ("id" varchar not null, "user_id" integer, "ip_address" varchar, "user_agent" text, "payload" text not null, "last_activity" integer not null, primary key ("id"));

CREATE TABLE "shifts" ("id" integer primary key autoincrement not null, "user_id" integer not null, "start_time" datetime not null, "end_time" datetime, "starting_cash" numeric not null default '0', "system_cash_revenue" numeric not null default '0', "system_qris_revenue" numeric not null default '0', "actual_physical_cash" numeric, "discrepancy" numeric, "note" text, "status" varchar check ("status" in ('OPEN', 'CLOSED')) not null default 'OPEN', "closed_at" datetime, "created_at" datetime, "updated_at" datetime, foreign key("user_id") references "users"("id") on delete cascade);

CREATE TABLE "units" ("id" integer primary key autoincrement not null, "code" varchar not null, "name" varchar not null, "type" varchar not null, "hourly_rate" numeric not null default '0', "status" varchar check ("status" in ('READY', 'BUSY', 'MAINTENANCE')) not null default 'READY', "location" varchar, "notes" text, "created_at" datetime, "updated_at" datetime);

CREATE TABLE "users" ("id" integer primary key autoincrement not null, "name" varchar not null, "username" varchar not null, "email" varchar, "email_verified_at" datetime, "password" varchar not null, "role" varchar check ("role" in ('OWNER', 'KASIR', 'CUSTOMER')) not null default 'KASIR', "is_active" tinyint(1) not null default ('1'), "remember_token" varchar, "created_at" datetime, "updated_at" datetime, "phone" varchar, "google_id" varchar);

CREATE INDEX "audit_logs_event_created_at_index" on "audit_logs" ("event", "created_at");

CREATE INDEX "audit_logs_event_index" on "audit_logs" ("event");

CREATE INDEX "bookings_console_id_start_time_index" on "bookings" ("console_id", "start_time");

CREATE UNIQUE INDEX "bookings_public_token_unique" on "bookings" ("public_token");

CREATE INDEX "bookings_status_index" on "bookings" ("status");

CREATE UNIQUE INDEX "failed_jobs_uuid_unique" on "failed_jobs" ("uuid");

CREATE INDEX "jobs_queue_index" on "jobs" ("queue");

CREATE INDEX "notifications_notifiable_type_notifiable_id_index" on "notifications" ("notifiable_type", "notifiable_id");

CREATE UNIQUE INDEX "orders_code_unique" on "orders" ("code");

CREATE INDEX "orders_rental_session_id_status_index" on "orders" ("rental_session_id", "status");

CREATE INDEX "orders_status_created_at_index" on "orders" ("status", "created_at");

CREATE INDEX "orders_status_index" on "orders" ("status");

CREATE UNIQUE INDEX "orders_token_unique" on "orders" ("token");

CREATE UNIQUE INDEX "products_barcode_unique" on "products" ("barcode");

CREATE INDEX "products_category_index" on "products" ("category");

CREATE INDEX "products_is_active_index" on "products" ("is_active");

CREATE INDEX "rate_packages_is_active_index" on "rate_packages" ("is_active");

CREATE INDEX "rate_packages_unit_type_index" on "rate_packages" ("unit_type");

CREATE UNIQUE INDEX "rental_requests_rental_request_code_unique" on "rental_requests" ("rental_request_code");

CREATE INDEX "rental_sessions_start_time_index" on "rental_sessions" ("start_time");

CREATE INDEX "rental_sessions_status_index" on "rental_sessions" ("status");

CREATE INDEX "rental_sessions_unit_id_status_index" on "rental_sessions" ("unit_id", "status");

CREATE INDEX "sessions_last_activity_index" on "sessions" ("last_activity");

CREATE INDEX "sessions_user_id_index" on "sessions" ("user_id");

CREATE INDEX "shifts_start_time_index" on "shifts" ("start_time");

CREATE INDEX "shifts_status_index" on "shifts" ("status");

CREATE INDEX "shifts_user_id_status_index" on "shifts" ("user_id", "status");

CREATE UNIQUE INDEX "units_code_unique" on "units" ("code");

CREATE INDEX "units_status_index" on "units" ("status");

CREATE INDEX "units_type_index" on "units" ("type");

CREATE UNIQUE INDEX "users_email_unique" on "users" ("email");

CREATE UNIQUE INDEX "users_google_id_unique" on "users" ("google_id");

CREATE UNIQUE INDEX "users_phone_unique" on "users" ("phone");

CREATE INDEX "users_role_index" on "users" ("role");

CREATE UNIQUE INDEX "users_username_unique" on "users" ("username");

COMMIT;
PRAGMA foreign_keys = ON;
