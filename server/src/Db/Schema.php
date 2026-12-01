<?php

declare(strict_types=1);

namespace EasyDev\Db;

final class Schema
{
    /** @return array<string, list<string>> */
    public static function migrations(): array
    {
        return [
            '001_initial' => [
                'CREATE TABLE users (
                    id {ID},
                    name {STR} NOT NULL,
                    email {STR} NULL,
                    password_hash {TEXT} NULL,
                    avatar_url {TEXT} NULL,
                    slack_user_id {STR} NULL,
                    role {STR} NOT NULL DEFAULT \'member\',
                    status {STR} NOT NULL DEFAULT \'pending\',
                    locale {STR} NOT NULL DEFAULT \'ja\',
                    daily_token_limit {INT} NULL,
                    notify_prefs {TEXT} NULL,
                    created_at {INT} NOT NULL,
                    last_login_at {INT} NULL
                ) {ENGINE}',
                'CREATE INDEX users_email ON users (email)',
                'CREATE TABLE auth_providers (
                    id {ID},
                    type {STR} NOT NULL,
                    name {STR} NOT NULL,
                    client_id {TEXT} NULL,
                    client_secret_enc {TEXT} NULL,
                    config {TEXT} NULL,
                    enabled {INT} NOT NULL DEFAULT 0,
                    sort {INT} NOT NULL DEFAULT 0,
                    created_at {INT} NOT NULL
                ) {ENGINE}',
                'CREATE TABLE user_identities (
                    id {ID},
                    user_id {INT} NOT NULL,
                    provider_id {INT} NOT NULL,
                    subject {STR} NOT NULL,
                    email {STR} NULL,
                    created_at {INT} NOT NULL,
                    UNIQUE (provider_id, subject)
                ) {ENGINE}',
                'CREATE TABLE settings (
                    name {STR} PRIMARY KEY,
                    value {LONGTEXT} NULL
                ) {ENGINE}',
                'CREATE TABLE repositories (
                    id {ID},
                    owner {STR} NOT NULL,
                    name {STR} NOT NULL,
                    installation_id {INT} NOT NULL,
                    base_branch {STR} NOT NULL,
                    description {TEXT} NULL,
                    guidance {TEXT} NULL,
                    protected_paths {TEXT} NULL,
                    preview_config {TEXT} NULL,
                    enabled {INT} NOT NULL DEFAULT 1,
                    created_at {INT} NOT NULL,
                    UNIQUE (owner, name)
                ) {ENGINE}',
                'CREATE TABLE tasks (
                    id {ID},
                    user_id {INT} NOT NULL,
                    repository_id {INT} NOT NULL,
                    title {TEXT} NOT NULL,
                    request {TEXT} NOT NULL,
                    base_branch {STR} NOT NULL,
                    base_sha {STR} NOT NULL,
                    branch {STR} NOT NULL,
                    state {STR} NOT NULL DEFAULT \'drafting\',
                    pr_number {INT} NULL,
                    pr_url {TEXT} NULL,
                    pr_state {STR} NULL,
                    review_state {STR} NULL,
                    checks_state {STR} NULL,
                    head_sha {STR} NULL,
                    created_at {INT} NOT NULL,
                    updated_at {INT} NOT NULL
                ) {ENGINE}',
                'CREATE INDEX tasks_user ON tasks (user_id, updated_at)',
                'CREATE INDEX tasks_pr ON tasks (repository_id, pr_number)',
                'CREATE TABLE messages (
                    id {ID},
                    task_id {INT} NOT NULL,
                    role {STR} NOT NULL,
                    content {LONGTEXT} NOT NULL,
                    created_at {INT} NOT NULL
                ) {ENGINE}',
                'CREATE INDEX messages_task ON messages (task_id, id)',
                'CREATE TABLE file_snapshots (
                    task_id {INT} NOT NULL,
                    path {PATH} NOT NULL,
                    content {LONGTEXT} NULL,
                    deleted {INT} NOT NULL DEFAULT 0,
                    updated_at {INT} NOT NULL,
                    PRIMARY KEY (task_id, path)
                ) {ENGINE}',
                'CREATE TABLE usage_logs (
                    id {ID},
                    user_id {INT} NOT NULL,
                    task_id {INT} NULL,
                    model {STR} NOT NULL,
                    input_tokens {INT} NOT NULL DEFAULT 0,
                    output_tokens {INT} NOT NULL DEFAULT 0,
                    cache_read_tokens {INT} NOT NULL DEFAULT 0,
                    cache_write_tokens {INT} NOT NULL DEFAULT 0,
                    created_at {INT} NOT NULL
                ) {ENGINE}',
                'CREATE INDEX usage_user ON usage_logs (user_id, created_at)',
                'CREATE TABLE pr_events (
                    id {ID},
                    task_id {INT} NOT NULL,
                    type {STR} NOT NULL,
                    actor {STR} NULL,
                    body {TEXT} NULL,
                    url {TEXT} NULL,
                    path {TEXT} NULL,
                    dedupe_key {STR} NULL UNIQUE,
                    created_at {INT} NOT NULL
                ) {ENGINE}',
                'CREATE INDEX pr_events_task ON pr_events (task_id, id)',
                'CREATE TABLE notifications (
                    dedupe_key {STR} PRIMARY KEY,
                    user_id {INT} NOT NULL,
                    created_at {INT} NOT NULL
                ) {ENGINE}',
                'CREATE TABLE media (
                    id {ID},
                    token {STR} NOT NULL UNIQUE,
                    task_id {INT} NOT NULL,
                    mime {STR} NOT NULL,
                    data {BLOB} NOT NULL,
                    created_at {INT} NOT NULL
                ) {ENGINE}',
            ],
            '002_auto_mode_and_app_requests' => [
                "ALTER TABLE tasks ADD COLUMN mode {STR} NOT NULL DEFAULT 'chat'",
                "ALTER TABLE tasks ADD COLUMN kind {STR} NOT NULL DEFAULT 'change'",
                'ALTER TABLE tasks ADD COLUMN auto_state {STR} NULL',
                'ALTER TABLE tasks ADD COLUMN auto_error {TEXT} NULL',
                'ALTER TABLE tasks ADD COLUMN auto_steps {INT} NOT NULL DEFAULT 0',
                'ALTER TABLE tasks ADD COLUMN auto_lease_until {INT} NULL',
                'CREATE INDEX tasks_auto ON tasks (auto_state)',
                'CREATE TABLE app_requests (
                    id {ID},
                    user_id {INT} NOT NULL,
                    title {STR} NOT NULL,
                    details {LONGTEXT} NOT NULL,
                    spec {LONGTEXT} NULL,
                    status {STR} NOT NULL DEFAULT \'pending\',
                    admin_note {TEXT} NULL,
                    repository_id {INT} NULL,
                    task_id {INT} NULL,
                    created_at {INT} NOT NULL,
                    updated_at {INT} NOT NULL
                ) {ENGINE}',
                'CREATE INDEX app_requests_user ON app_requests (user_id, updated_at)',
            ],
            // Who typed each chat message, so the admin team can continue a member's chat visibly.
            '003_message_authors' => [
                'ALTER TABLE messages ADD COLUMN user_id {INT} NULL',
            ],
        ];
    }
}
