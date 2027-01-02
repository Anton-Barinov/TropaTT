
/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `activity_feed` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `entity_type` varchar(64) DEFAULT NULL,
  `entity_public_id` varchar(64) DEFAULT NULL,
  `action` varchar(64) DEFAULT NULL,
  `actor_public_id` varchar(64) DEFAULT NULL,
  `payload` text DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_activity_feed_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `agent_memory` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `owner_user_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `scope` varchar(64) NOT NULL DEFAULT 'global',
  `visibility` enum('private','swarm_run','project') NOT NULL DEFAULT 'private',
  `swarm_run_id` char(32) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `project_public_id` varchar(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `key_name` varchar(190) NOT NULL,
  `value_text` longtext NOT NULL,
  `value_type` varchar(32) NOT NULL DEFAULT 'string',
  `metadata_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`metadata_json`)),
  `expires_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_agent_memory_public_id` (`public_id`),
  UNIQUE KEY `uq_agent_memory_owner_scope_key` (`organization_id`,`owner_user_id`,`scope`,`key_name`),
  KEY `idx_agent_memory_scope` (`scope`),
  KEY `idx_agent_memory_owner` (`owner_user_id`),
  KEY `idx_agent_memory_org_owner_scope` (`organization_id`,`owner_user_id`,`scope`),
  KEY `idx_agent_memory_updated` (`updated_at`),
  KEY `idx_agent_memory_expires` (`expires_at`),
  KEY `idx_agent_memory_swarm_run` (`organization_id`,`visibility`,`swarm_run_id`),
  KEY `idx_agent_memory_project` (`organization_id`,`visibility`,`project_public_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `agent_experience` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `owner_user_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `context_type` varchar(64) NOT NULL DEFAULT 'general',
  `transfer_key` varchar(160) NOT NULL DEFAULT '',
  `outcome` varchar(16) NOT NULL DEFAULT 'success',
  `confidence` tinyint unsigned NOT NULL DEFAULT 3,
  `situation` text NOT NULL,
  `action_taken` text NOT NULL,
  `expected_result` text DEFAULT NULL,
  `actual_result` text DEFAULT NULL,
  `lesson` text NOT NULL,
  `tags_json` mediumtext DEFAULT NULL,
  `project_public_id` varchar(64) DEFAULT NULL,
  `task_public_id` varchar(64) DEFAULT NULL,
  `metadata_json` mediumtext DEFAULT NULL,
  `superseded_by_public_id` varchar(64) DEFAULT NULL,
  `superseded_at` datetime DEFAULT NULL,
  `row_version` int(10) unsigned NOT NULL DEFAULT 1,
  `applications_success` int(10) unsigned NOT NULL DEFAULT 0,
  `applications_failure` int(10) unsigned NOT NULL DEFAULT 0,
  `last_feedback_at` datetime DEFAULT NULL,
  `last_feedback_note` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_agent_experience_public_id` (`public_id`),
  KEY `idx_agent_experience_owner_updated` (`organization_id`,`owner_user_id`,`updated_at`),
  KEY `idx_agent_experience_owner_outcome` (`organization_id`,`owner_user_id`,`outcome`),
  KEY `idx_agent_experience_owner_transfer` (`organization_id`,`owner_user_id`,`transfer_key`),
  KEY `idx_agent_experience_owner_context` (`organization_id`,`owner_user_id`,`context_type`),
  KEY `idx_agent_experience_owner_task` (`organization_id`,`owner_user_id`,`task_public_id`),
  KEY `idx_agent_experience_owner_project` (`organization_id`,`owner_user_id`,`project_public_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `ai_intent_settings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `intent_code` varchar(128) DEFAULT NULL,
  `provider_id` int(11) DEFAULT NULL,
  `model` varchar(190) DEFAULT NULL,
  `feature_flag` varchar(128) DEFAULT NULL,
  `required_permission` varchar(128) DEFAULT NULL,
  `allow_sensitive_context` int(11) DEFAULT 0,
  `max_tokens` int(11) DEFAULT NULL,
  `temperature` varchar(16) DEFAULT NULL,
  `is_enabled` int(11) DEFAULT 1,
  `intent_payload` text DEFAULT NULL,
  `created_by_user_id` int(11) DEFAULT NULL,
  `updated_by_user_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  UNIQUE KEY `intent_code` (`intent_code`),
  KEY `idx_ai_intent_settings_provider` (`provider_id`),
  KEY `idx_ai_intent_settings_intent_created` (`intent_code`,`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `ai_jobs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `job_type` varchar(64) DEFAULT NULL,
  `action_type` varchar(128) DEFAULT NULL,
  `intent_code` varchar(128) DEFAULT NULL,
  `status` varchar(32) DEFAULT NULL,
  `requested_by_user_id` int(11) DEFAULT NULL,
  `scope_type` varchar(64) DEFAULT NULL,
  `scope_public_id` varchar(64) DEFAULT NULL,
  `idempotency_key_hash` varchar(255) DEFAULT NULL,
  `payload_json` text DEFAULT NULL,
  `result_json` mediumtext DEFAULT NULL,
  `error_code` varchar(64) DEFAULT NULL,
  `error_message` text DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `started_at` datetime DEFAULT NULL,
  `finished_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_ai_jobs_status_created` (`status`,`created_at`),
  KEY `idx_ai_jobs_action_created` (`action_type`,`created_at`),
  KEY `idx_ai_jobs_actor_created` (`requested_by_user_id`,`created_at`),
  KEY `idx_ai_jobs_public_id` (`public_id`),
  KEY `idx_ai_jobs_intent_created` (`intent_code`,`created_at`),
  KEY `idx_ai_jobs_scope_created` (`scope_type`,`scope_public_id`,`created_at`),
  KEY `idx_ai_jobs_status_created_v2` (`status`,`created_at`),
  KEY `idx_ai_jobs_actor_created_v2` (`requested_by_user_id`,`created_at`),
  KEY `idx_ai_jobs_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `ai_json_schemas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `intent_code` varchar(128) DEFAULT NULL,
  `schema_version` varchar(32) DEFAULT NULL,
  `schema_json` text DEFAULT NULL,
  `is_active` int(11) DEFAULT 1,
  `created_by_user_id` int(11) DEFAULT NULL,
  `updated_by_user_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_ai_json_schemas_intent` (`intent_code`),
  KEY `idx_ai_json_schemas_public_id` (`public_id`),
  KEY `idx_ai_json_schemas_intent_created` (`intent_code`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `ai_prompt_templates` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `intent_code` varchar(128) DEFAULT NULL,
  `locale` varchar(16) DEFAULT NULL,
  `version` int(11) DEFAULT 1,
  `template_text` text DEFAULT NULL,
  `is_active` int(11) DEFAULT 1,
  `created_by_user_id` int(11) DEFAULT NULL,
  `updated_by_user_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_ai_prompt_templates_intent_locale` (`intent_code`,`locale`),
  KEY `idx_ai_prompt_templates_public_id` (`public_id`),
  KEY `idx_ai_prompt_templates_intent_created` (`intent_code`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `ai_provider_secrets` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `provider_id` int(11) DEFAULT NULL,
  `secret_encrypted` text DEFAULT NULL,
  `key_hint` varchar(64) DEFAULT NULL,
  `rotated_at` datetime DEFAULT NULL,
  `created_by_user_id` int(11) DEFAULT NULL,
  `updated_by_user_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  UNIQUE KEY `uq_ai_provider_secrets_provider_id` (`provider_id`),
  KEY `idx_ai_provider_secrets_public_id` (`public_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `ai_providers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `provider_code` varchar(64) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `base_url` text DEFAULT NULL,
  `api_path` varchar(255) DEFAULT NULL,
  `default_model` varchar(190) DEFAULT NULL,
  `timeout_ms` int(11) DEFAULT NULL,
  `max_tokens` int(11) DEFAULT NULL,
  `temperature` varchar(16) DEFAULT NULL,
  `extra_headers` text DEFAULT NULL,
  `provider_payload` text DEFAULT NULL,
  `is_active` int(11) DEFAULT 1,
  `is_default` int(11) DEFAULT 0,
  `created_by_user_id` int(11) DEFAULT NULL,
  `updated_by_user_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `uq_ai_providers_provider_code_active` (`provider_code`,`is_active`),
  KEY `idx_ai_providers_default_active` (`is_default`,`is_active`),
  KEY `idx_ai_providers_public_id` (`public_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `ai_suggestions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `intent_code` varchar(128) DEFAULT NULL,
  `entity_type` varchar(64) DEFAULT NULL,
  `entity_public_id` varchar(64) DEFAULT NULL,
  `summary` text DEFAULT NULL,
  `suggestion_json` text DEFAULT NULL,
  `status` varchar(32) DEFAULT 'draft',
  `created_by_user_id` int(11) DEFAULT NULL,
  `confirmed_by_user_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `expires_at` datetime DEFAULT NULL,
  `input_hash` varchar(64) DEFAULT NULL,
  `cache_key` varchar(64) DEFAULT NULL,
  `dependency_fingerprint` varchar(64) DEFAULT NULL,
  `cache_status` varchar(32) DEFAULT NULL,
  `stale_reason` varchar(64) DEFAULT NULL,
  `date_bucket` varchar(32) DEFAULT NULL,
  `provider_public_id` varchar(64) DEFAULT NULL,
  `provider_code` varchar(64) DEFAULT NULL,
  `model` varchar(190) DEFAULT NULL,
  `last_used_at` datetime DEFAULT NULL,
  `usage_count` int(11) DEFAULT 0,
  `request_id` varchar(64) DEFAULT NULL,
  `invalidated_at` datetime DEFAULT NULL,
  `result_meta_json` text DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_ai_suggestions_scope` (`entity_type`,`entity_public_id`,`created_at`),
  KEY `idx_ai_suggestions_actor` (`created_by_user_id`,`created_at`),
  KEY `idx_ai_suggestions_public_id` (`public_id`),
  KEY `idx_ai_suggestions_intent_created` (`intent_code`,`created_at`),
  KEY `idx_ai_suggestions_entity_created` (`entity_type`,`entity_public_id`,`created_at`),
  KEY `idx_ai_suggestions_status_created` (`status`,`created_at`),
  KEY `idx_ai_suggestions_actor_created_v2` (`created_by_user_id`,`created_at`),
  KEY `idx_ai_suggestions_input_hash_scope` (`intent_code`,`entity_type`,`entity_public_id`,`input_hash`),
  KEY `idx_ai_suggestions_cache_lookup_v2` (`created_by_user_id`,`intent_code`,`entity_type`,`entity_public_id`,`cache_key`,`created_at`),
  KEY `idx_ai_suggestions_cache_status_v2` (`cache_status`,`created_at`),
  KEY `idx_ai_suggestions_organization_created` (`organization_id`,`intent_code`,`entity_type`,`entity_public_id`,`created_at`),
  KEY `idx_ai_suggestions_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `ai_usage_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `provider_public_id` varchar(64) DEFAULT NULL,
  `action_type` varchar(128) DEFAULT NULL,
  `intent_code` varchar(128) DEFAULT NULL,
  `status` varchar(32) DEFAULT NULL,
  `error_code` varchar(64) DEFAULT NULL,
  `request_tokens` int(11) DEFAULT NULL,
  `response_tokens` int(11) DEFAULT NULL,
  `total_tokens` int(11) DEFAULT NULL,
  `latency_ms` int(11) DEFAULT NULL,
  `is_sensitive_context` int(11) DEFAULT 0,
  `request_meta` text DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_ai_usage_logs_actor_created` (`user_id`,`created_at`),
  KEY `idx_ai_usage_logs_action_created` (`action_type`,`created_at`),
  KEY `idx_ai_usage_logs_public_id` (`public_id`),
  KEY `idx_ai_usage_logs_intent_created` (`intent_code`,`created_at`),
  KEY `idx_ai_usage_logs_status_created` (`status`,`created_at`),
  KEY `idx_ai_usage_logs_actor_created_v2` (`user_id`,`created_at`),
  KEY `idx_ai_usage_logs_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `api_clients` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `scopes` text DEFAULT NULL,
  `is_active` int(11) DEFAULT 1,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_api_clients_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `api_keys` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `client_id` int(11) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `name` varchar(255) DEFAULT NULL,
  `key_hash` varchar(255) DEFAULT NULL,
  `scopes` text DEFAULT NULL,
  `expires_at` datetime DEFAULT NULL,
  `revoked_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `key_preview` varchar(64) DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  `bound_resource_type` varchar(32) DEFAULT NULL,
  `bound_resource_public_id` varchar(64) DEFAULT NULL,
  `proposal_only` tinyint(1) NOT NULL DEFAULT 0,
  `default_agent_id` varchar(96) DEFAULT NULL,
  `default_role` varchar(32) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_api_keys_organization` (`organization_id`),
  KEY `idx_api_keys_bound_resource` (`bound_resource_type`, `bound_resource_public_id`),
  KEY `idx_api_keys_key_hash` (`key_hash`(191)),
  KEY `idx_api_keys_client_revoked` (`client_id`,`revoked_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `oauth_clients` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `client_id` varchar(512) NOT NULL,
  `client_name` varchar(255) NOT NULL,
  `redirect_uris` longtext NOT NULL,
  `grant_types` varchar(255) NOT NULL DEFAULT 'authorization_code refresh_token',
  `scopes` longtext DEFAULT NULL,
  `token_endpoint_auth_method` varchar(32) NOT NULL DEFAULT 'none',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_oauth_clients_public_id` (`public_id`),
  UNIQUE KEY `uq_oauth_clients_client_id` (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `oauth_authorization_codes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `code_hash` varchar(128) NOT NULL,
  `client_id` varchar(512) NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `redirect_uri` varchar(1000) NOT NULL,
  `scope` text NOT NULL,
  `code_challenge` varchar(128) NOT NULL,
  `code_challenge_method` varchar(16) NOT NULL DEFAULT 'S256',
  `resource` varchar(255) NOT NULL,
  `expires_at` datetime NOT NULL,
  `consumed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_oauth_codes_public_id` (`public_id`),
  UNIQUE KEY `uq_oauth_codes_hash` (`code_hash`),
  KEY `idx_oauth_codes_client` (`client_id`),
  KEY `idx_oauth_codes_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `oauth_tokens` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `client_id` varchar(512) NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `access_token_hash` varchar(128) NOT NULL,
  `refresh_token_hash` varchar(128) DEFAULT NULL,
  `scope` text NOT NULL,
  `resource` varchar(255) NOT NULL,
  `access_expires_at` datetime NOT NULL,
  `refresh_expires_at` datetime DEFAULT NULL,
  `revoked_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_oauth_tokens_public_id` (`public_id`),
  UNIQUE KEY `uq_oauth_tokens_access` (`access_token_hash`),
  UNIQUE KEY `uq_oauth_tokens_refresh` (`refresh_token_hash`),
  KEY `idx_oauth_tokens_user` (`user_id`),
  KEY `idx_oauth_tokens_client` (`client_id`),
  KEY `idx_oauth_tokens_access_expires` (`access_expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `mcp_action_ledger` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `request_id` varchar(64) DEFAULT NULL,
  `correlation_id` varchar(64) DEFAULT NULL,
  `actor_public_id` varchar(64) DEFAULT NULL,
  `credential_public_id` varchar(80) DEFAULT NULL,
  `organization_public_id` varchar(64) DEFAULT NULL,
  `oauth_client_id` varchar(128) DEFAULT NULL,
  `transport` varchar(32) DEFAULT NULL,
  `tool` varchar(128) NOT NULL,
  `action` varchar(64) DEFAULT NULL,
  `method` varchar(64) NOT NULL DEFAULT 'tools/call',
  `arguments_sha256` varchar(64) DEFAULT NULL,
  `status` varchar(16) NOT NULL DEFAULT 'ok',
  `is_error` tinyint(1) NOT NULL DEFAULT 0,
  `result_code` varchar(64) DEFAULT NULL,
  `error_code` varchar(64) DEFAULT NULL,
  `dry_run` tinyint(1) NOT NULL DEFAULT 0,
  `approval_public_id` varchar(64) DEFAULT NULL,
  `duration_ms` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_mcp_ledger_public_id` (`public_id`),
  KEY `idx_mcp_ledger_created` (`created_at`),
  KEY `idx_mcp_ledger_tool_created` (`tool`,`created_at`),
  KEY `idx_mcp_ledger_actor_created` (`actor_public_id`,`created_at`),
  KEY `idx_mcp_ledger_org_created` (`organization_public_id`,`created_at`),
  KEY `idx_mcp_ledger_status_created` (`status`,`created_at`),
  KEY `idx_mcp_ledger_request` (`request_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `mcp_concurrency_leases` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `scope_key` varchar(190) NOT NULL,
  `actor_public_id` varchar(64) DEFAULT NULL,
  `tool` varchar(128) DEFAULT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_mcp_concurrency_public_id` (`public_id`),
  KEY `idx_mcp_concurrency_scope_expires` (`scope_key`,`expires_at`),
  KEY `idx_mcp_concurrency_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `mcp_tasks` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `task_id` varchar(80) NOT NULL,
  `tool` varchar(128) NOT NULL,
  `arguments_payload` mediumtext NOT NULL,
  `result_payload` mediumtext DEFAULT NULL,
  `error_payload` mediumtext DEFAULT NULL,
  `status` varchar(24) NOT NULL DEFAULT 'pending',
  `status_message` varchar(255) DEFAULT NULL,
  `progress_current` int(11) DEFAULT NULL,
  `progress_total` int(11) DEFAULT NULL,
  `credential_payload` mediumtext DEFAULT NULL,
  `actor_user_id` bigint(20) unsigned DEFAULT NULL,
  `actor_public_id` varchar(64) DEFAULT NULL,
  `organization_id` bigint(20) unsigned DEFAULT NULL,
  `organization_public_id` varchar(64) DEFAULT NULL,
  `cancel_requested` tinyint(1) NOT NULL DEFAULT 0,
  `attempts` int(11) NOT NULL DEFAULT 0,
  `claim_token` varchar(64) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `started_at` datetime DEFAULT NULL,
  `finished_at` datetime DEFAULT NULL,
  `expires_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_mcp_tasks_task_id` (`task_id`),
  KEY `idx_mcp_tasks_status_created` (`status`,`created_at`),
  KEY `idx_mcp_tasks_expires` (`expires_at`),
  KEY `idx_mcp_tasks_actor` (`actor_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
CREATE TABLE IF NOT EXISTS `approval_requests` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `entity_type` varchar(64) DEFAULT NULL,
  `entity_public_id` varchar(64) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `requester_user_id` int(11) DEFAULT NULL,
  `status` varchar(32) DEFAULT NULL,
  `comment` text DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  `action_tool` varchar(128) DEFAULT NULL,
  `action_hash` varchar(64) DEFAULT NULL,
  `action_preview_json` text DEFAULT NULL,
  `action_credential_hash` varchar(64) DEFAULT NULL,
  `expires_at` datetime DEFAULT NULL,
  `used_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_approval_requests_organization` (`organization_id`),
  KEY `idx_approval_requests_action` (`entity_type`,`action_tool`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `approval_steps` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `request_id` int(11) DEFAULT NULL,
  `reviewer_user_id` int(11) DEFAULT NULL,
  `status` varchar(32) DEFAULT NULL,
  `comment` text DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_approval_steps_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `actor_public_id` varchar(64) DEFAULT NULL,
  `entity_type` varchar(64) DEFAULT NULL,
  `entity_public_id` varchar(64) DEFAULT NULL,
  `action` varchar(64) DEFAULT NULL,
  `details` text DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_audit_entity` (`entity_type`,`entity_public_id`),
  KEY `idx_audit_logs_created` (`created_at`),
  KEY `idx_audit_logs_actor_created` (`actor_public_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `automation_rules` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `trigger_code` varchar(64) DEFAULT NULL,
  `action_code` varchar(64) DEFAULT NULL,
  `payload` text DEFAULT NULL,
  `is_enabled` int(11) DEFAULT 1,
  `created_by_user_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  `row_version` int(10) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_automation_rules_created_by` (`created_by_user_id`),
  KEY `idx_automation_rules_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `automation_runs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `rule_id` int(11) DEFAULT NULL,
  `status` varchar(32) DEFAULT NULL,
  `error` text DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_automation_runs_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `business_calendars` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `timezone` varchar(64) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_business_calendars_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `calendar_event_attendees` (
  `event_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'accepted',
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`event_id`,`user_id`),
  KEY `idx_calendar_event_attendees_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `calendar_events` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `starts_at` datetime DEFAULT NULL,
  `ends_at` datetime DEFAULT NULL,
  `owner_user_id` int(11) DEFAULT NULL,
  `project_id` int(11) DEFAULT NULL,
  `task_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `source_type` varchar(64) DEFAULT NULL,
  `source_owner_user_id` int(11) DEFAULT NULL,
  `source_external_id` varchar(255) DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  `row_version` int(10) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_calendar_events_source_owner` (`source_type`,`source_owner_user_id`),
  KEY `idx_calendar_events_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `chat_message_audit_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `message_id` int(11) NOT NULL,
  `chat_id` int(11) NOT NULL,
  `actor_user_id` int(11) NOT NULL,
  `action` varchar(32) DEFAULT NULL,
  `before_text` longtext DEFAULT NULL,
  `after_text` longtext DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_chat_message_audit_logs_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `chat_messages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `chat_id` int(11) NOT NULL,
  `sender_user_id` int(11) NOT NULL,
  `reply_to_message_id` int(11) DEFAULT NULL,
  `message_type` varchar(32) NOT NULL DEFAULT 'text',
  `text` text NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `edited_at` datetime DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `deleted_by_user_id` int(11) DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  `row_version` int(10) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_chat_messages_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `chat_participants` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `chat_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `role` varchar(32) NOT NULL DEFAULT 'member',
  `is_favorite` tinyint(1) NOT NULL DEFAULT 0,
  `muted_until` datetime DEFAULT NULL,
  `joined_at` datetime NOT NULL DEFAULT current_timestamp(),
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_chat_participant` (`chat_id`,`user_id`),
  KEY `idx_chat_participants_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `chat_read_markers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `chat_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `last_read_message_id` int(11) NOT NULL DEFAULT 0,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_chat_read` (`chat_id`,`user_id`),
  KEY `idx_chat_read_markers_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `chats` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `title` varchar(255) NOT NULL,
  `type` varchar(32) NOT NULL DEFAULT 'direct',
  `project_id` int(11) DEFAULT NULL,
  `team_id` int(11) DEFAULT NULL,
  `last_message_at` datetime DEFAULT NULL,
  `created_by_user_id` int(11) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `archived_at` datetime DEFAULT NULL,
  `archived_by_user_id` int(11) DEFAULT NULL,
  `archived_participant_ids` text DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_chats_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `checklist_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `checklist_id` int(11) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `is_done` int(11) DEFAULT 0,
  `sort_order` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_checklist_items_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `checklists` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `task_id` int(11) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_checklists_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `clients` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `company_id` int(11) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `client_type` varchar(32) DEFAULT NULL,
  `legal_name` varchar(255) DEFAULT NULL,
  `person_last_name` varchar(120) DEFAULT NULL,
  `person_first_name` varchar(120) DEFAULT NULL,
  `person_middle_name` varchar(120) DEFAULT NULL,
  `person_birth_date` date DEFAULT NULL,
  `tax_inn` varchar(32) DEFAULT NULL,
  `tax_kpp` varchar(32) DEFAULT NULL,
  `tax_ogrn` varchar(32) DEFAULT NULL,
  `tax_ogrnip` varchar(32) DEFAULT NULL,
  `bank_account` varchar(34) DEFAULT NULL,
  `bank_name` varchar(255) DEFAULT NULL,
  `bank_bik` varchar(9) DEFAULT NULL,
  `bank_corr_account` varchar(34) DEFAULT NULL,
  `website` varchar(2048) DEFAULT NULL,
  `messenger` varchar(190) DEFAULT NULL,
  `address_legal` text DEFAULT NULL,
  `address_postal` text DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `extra_attributes` text DEFAULT NULL,
  `email` varchar(190) DEFAULT NULL,
  `phone` varchar(64) DEFAULT NULL,
  `status` varchar(64) DEFAULT NULL,
  `created_by_user_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_clients_created_by` (`created_by_user_id`),
  KEY `idx_clients_type` (`client_type`),
  KEY `idx_clients_tax_inn` (`tax_inn`),
  KEY `idx_clients_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `comment_drafts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `task_id` int(11) DEFAULT NULL,
  `body` text DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  UNIQUE KEY `uq_comment_drafts_user_task` (`user_id`,`task_id`),
  KEY `idx_comment_drafts_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `comments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `task_id` int(11) DEFAULT NULL,
  `project_id` int(11) DEFAULT NULL,
  `entity_type` varchar(64) DEFAULT NULL,
  `entity_public_id` varchar(64) DEFAULT NULL,
  `author_user_id` int(11) DEFAULT NULL,
  `body` text DEFAULT NULL,
  `visibility` varchar(32) DEFAULT 'internal',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  `row_version` int(10) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_comments_task` (`task_id`),
  KEY `idx_comments_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `companies` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `created_by_user_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_companies_created_by` (`created_by_user_id`),
  KEY `idx_companies_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `contacts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `company_id` int(11) DEFAULT NULL,
  `client_id` int(11) DEFAULT NULL,
  `counterparty_id` int(11) DEFAULT NULL,
  `role` varchar(64) DEFAULT NULL,
  `is_primary` tinyint(1) NOT NULL DEFAULT 0,
  `full_name` varchar(255) DEFAULT NULL,
  `email` varchar(190) DEFAULT NULL,
  `phone` varchar(64) DEFAULT NULL,
  `created_by_user_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  `row_version` int(10) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_contacts_created_by` (`created_by_user_id`),
  KEY `idx_contacts_counterparty` (`counterparty_id`),
  KEY `idx_contacts_user_id` (`user_id`),
  KEY `idx_contacts_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `core_update_history` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `job_id` varchar(100) NOT NULL,
  `from_version` varchar(50) DEFAULT NULL,
  `from_build` varchar(50) DEFAULT NULL,
  `from_sha` char(40) DEFAULT NULL,
  `to_version` varchar(50) NOT NULL,
  `to_build` varchar(50) NOT NULL,
  `to_sha` char(40) NOT NULL,
  `channel` varchar(50) NOT NULL,
  `status` enum('started','success','failed','rolled_back') NOT NULL,
  `risk_level` varchar(20) DEFAULT NULL,
  `package_type` varchar(20) DEFAULT NULL,
  `backup_id` varchar(100) DEFAULT NULL,
  `started_at` datetime NOT NULL,
  `finished_at` datetime DEFAULT NULL,
  `error_message` text DEFAULT NULL,
  `created_by_user_id` bigint(20) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_core_update_job` (`job_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `core_update_log` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `job_id` varchar(100) NOT NULL,
  `level` enum('debug','info','warning','error') NOT NULL,
  `step` varchar(100) DEFAULT NULL,
  `message` text NOT NULL,
  `context` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`context`)),
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_core_update_log_job` (`job_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `counterparties` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `created_by_user_id` int(11) DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `counterparty_type` varchar(32) NOT NULL DEFAULT 'organization',
  `status` varchar(64) NOT NULL DEFAULT 'active',
  `legal_name` varchar(255) DEFAULT NULL,
  `person_last_name` varchar(120) DEFAULT NULL,
  `person_first_name` varchar(120) DEFAULT NULL,
  `person_middle_name` varchar(120) DEFAULT NULL,
  `person_birth_date` date DEFAULT NULL,
  `tax_inn` varchar(32) DEFAULT NULL,
  `tax_kpp` varchar(32) DEFAULT NULL,
  `tax_ogrn` varchar(32) DEFAULT NULL,
  `tax_ogrnip` varchar(32) DEFAULT NULL,
  `bank_account` varchar(34) DEFAULT NULL,
  `bank_name` varchar(255) DEFAULT NULL,
  `bank_bik` varchar(9) DEFAULT NULL,
  `bank_corr_account` varchar(34) DEFAULT NULL,
  `website` varchar(2048) DEFAULT NULL,
  `messenger` varchar(190) DEFAULT NULL,
  `address_legal` text DEFAULT NULL,
  `address_postal` text DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `extra_attributes` text DEFAULT NULL,
  `email` varchar(190) DEFAULT NULL,
  `phone` varchar(64) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `address_actual` text DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  `row_version` int(10) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_counterparties_type` (`counterparty_type`),
  KEY `idx_counterparties_status` (`status`),
  KEY `idx_counterparties_created_by` (`created_by_user_id`),
  KEY `idx_counterparties_tax_inn` (`tax_inn`),
  KEY `idx_counterparties_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `crm_wip_limits` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `max_tasks` int(10) unsigned NOT NULL DEFAULT 5,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_crm_wip_limits_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `crm_wip_scope_limits` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `scope_type` varchar(16) NOT NULL,
  `scope_id` int(10) unsigned NOT NULL,
  `max_tasks` int(10) unsigned NOT NULL DEFAULT 5,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_crm_wip_scope_limits` (`scope_type`,`scope_id`),
  KEY `idx_crm_wip_scope_limits_type_active` (`scope_type`,`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `custom_field_values` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `field_id` int(11) DEFAULT NULL,
  `entity_type` varchar(64) DEFAULT NULL,
  `entity_public_id` varchar(64) DEFAULT NULL,
  `value` text DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_custom_field_values_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `custom_fields` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `scope` varchar(64) DEFAULT NULL,
  `code` varchar(64) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `type` varchar(64) DEFAULT NULL,
  `options` text DEFAULT NULL,
  `is_required` int(11) DEFAULT 0,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  `row_version` int(10) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_custom_fields_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `cycle_snapshots` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `cycle_id` bigint(20) unsigned NOT NULL,
  `snapshot_date` date NOT NULL,
  `total_tasks` int(11) NOT NULL DEFAULT 0,
  `completed_tasks` int(11) NOT NULL DEFAULT 0,
  `open_tasks` int(11) NOT NULL DEFAULT 0,
  `overdue_tasks` int(11) NOT NULL DEFAULT 0,
  `unassigned_tasks` int(11) NOT NULL DEFAULT 0,
  `payload_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`payload_json`)),
  `created_at` datetime NOT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cycle_snapshots_public_id` (`public_id`),
  UNIQUE KEY `uq_cycle_snapshots_cycle_date` (`cycle_id`,`snapshot_date`),
  KEY `idx_cycle_snapshots_cycle_created` (`cycle_id`,`created_at`),
  KEY `idx_cycle_snapshots_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `cycle_tasks` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `cycle_id` bigint(20) unsigned NOT NULL,
  `task_id` bigint(20) unsigned NOT NULL,
  `active_key` varchar(191) DEFAULT NULL,
  `added_by_user_id` bigint(20) unsigned NOT NULL,
  `added_at` datetime NOT NULL,
  `removed_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `removed_at` datetime DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 65535,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cycle_tasks_public_id` (`public_id`),
  UNIQUE KEY `uq_cycle_tasks_active_key` (`active_key`),
  KEY `idx_cycle_tasks_cycle_active` (`cycle_id`,`deleted_at`),
  KEY `idx_cycle_tasks_task_active` (`task_id`,`deleted_at`),
  KEY `idx_cycle_tasks_added_by` (`added_by_user_id`,`added_at`),
  KEY `idx_cycle_tasks_removed_at` (`removed_at`),
  KEY `idx_cycle_tasks_deleted_at` (`deleted_at`),
  KEY `idx_cycle_tasks_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `departments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `manager_user_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_departments_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `entity_tags` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `entity_type` varchar(32) DEFAULT NULL,
  `entity_public_id` varchar(64) DEFAULT NULL,
  `tag_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_entity_tags_entity` (`entity_type`,`entity_public_id`),
  KEY `idx_entity_tags_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `estimate_options` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `estimate_set_id` bigint(20) unsigned NOT NULL,
  `label` varchar(255) NOT NULL,
  `code` varchar(64) NOT NULL,
  `numeric_value` decimal(12,2) DEFAULT NULL,
  `color` varchar(32) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `is_default` tinyint(1) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `active_key` varchar(191) DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 65535,
  `created_by_user_id` bigint(20) unsigned NOT NULL DEFAULT 1,
  `updated_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `row_version` int(11) NOT NULL DEFAULT 1,
  `archived_at` datetime DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_estimate_options_public_id` (`public_id`),
  UNIQUE KEY `uq_estimate_options_active_key` (`active_key`),
  KEY `idx_estimate_options_set_active` (`estimate_set_id`,`is_active`),
  KEY `idx_estimate_options_set_sort` (`estimate_set_id`,`sort_order`),
  KEY `idx_estimate_options_numeric` (`numeric_value`),
  KEY `idx_estimate_options_deleted_at` (`deleted_at`),
  KEY `idx_estimate_options_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `estimate_sets` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `scope_type` varchar(32) NOT NULL DEFAULT 'project',
  `project_id` bigint(20) unsigned DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `code` varchar(64) NOT NULL,
  `estimate_type` varchar(64) NOT NULL DEFAULT 'custom',
  `unit_label` varchar(32) DEFAULT NULL,
  `currency_code` varchar(8) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `is_default` tinyint(1) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `is_locked` tinyint(1) NOT NULL DEFAULT 0,
  `active_key` varchar(191) DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 65535,
  `created_by_user_id` bigint(20) unsigned NOT NULL DEFAULT 1,
  `updated_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `row_version` int(11) NOT NULL DEFAULT 1,
  `archived_at` datetime DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_estimate_sets_public_id` (`public_id`),
  UNIQUE KEY `uq_estimate_sets_active_key` (`active_key`),
  KEY `idx_estimate_sets_scope` (`scope_type`,`project_id`),
  KEY `idx_estimate_sets_project_active` (`project_id`,`is_active`),
  KEY `idx_estimate_sets_type` (`estimate_type`),
  KEY `idx_estimate_sets_code` (`code`),
  KEY `idx_estimate_sets_archived_at` (`archived_at`),
  KEY `idx_estimate_sets_deleted_at` (`deleted_at`),
  KEY `idx_estimate_sets_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `export_jobs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `type` varchar(64) DEFAULT NULL,
  `status` varchar(32) DEFAULT NULL,
  `payload` text DEFAULT NULL,
  `result` text DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `attempts` int(11) NOT NULL DEFAULT 0,
  `next_run_at` datetime DEFAULT NULL,
  `locked_at` datetime DEFAULT NULL,
  `started_at` datetime DEFAULT NULL,
  `finished_at` datetime DEFAULT NULL,
  `last_error` text DEFAULT NULL,
  `dead_letter` int(11) NOT NULL DEFAULT 0,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_export_jobs_queue_runnable` (`status`,`dead_letter`,`next_run_at`,`locked_at`,`created_at`),
  KEY `idx_export_jobs_attempts` (`attempts`,`updated_at`),
  KEY `idx_export_jobs_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `external_user_project_access` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `project_id` bigint(20) unsigned NOT NULL,
  `granted_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ext_user_project_access` (`user_id`,`project_id`),
  KEY `idx_ext_user_project_access_user` (`user_id`),
  KEY `idx_ext_user_project_access_project` (`project_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `favorites` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `entity_type` varchar(64) DEFAULT NULL,
  `entity_public_id` varchar(64) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_favorites_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `feature_flags` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `code` varchar(128) DEFAULT NULL,
  `is_enabled` int(11) DEFAULT 1,
  `payload` text DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  UNIQUE KEY `uq_feature_flags_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `files` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `entity_type` varchar(32) DEFAULT NULL,
  `entity_public_id` varchar(64) DEFAULT NULL,
  `uploader_user_id` int(11) DEFAULT NULL,
  `original_name` varchar(255) DEFAULT NULL,
  `storage_path` text DEFAULT NULL,
  `mime_type` varchar(128) DEFAULT NULL,
  `size_bytes` bigint(20) DEFAULT NULL,
  `is_deleted` int(11) DEFAULT 0,
  `created_at` datetime DEFAULT NULL,
  `source_type` varchar(64) DEFAULT NULL,
  `source_id` varchar(255) DEFAULT NULL,
  `source_url` varchar(2048) DEFAULT NULL,
  `checksum` char(64) DEFAULT NULL,
  `source_payload_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`source_payload_json`)),
  `deleted_at` datetime DEFAULT NULL,
  `is_internal` tinyint(1) NOT NULL DEFAULT 0,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_files_entity` (`entity_type`,`entity_public_id`),
  KEY `idx_files_source` (`source_type`,`source_id`),
  KEY `idx_files_is_internal` (`is_internal`),
  KEY `idx_files_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `google_calendar_connections` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `user_id` int(11) NOT NULL,
  `google_account_email` varchar(190) DEFAULT NULL,
  `refresh_token_encrypted` text NOT NULL,
  `access_token_encrypted` text DEFAULT NULL,
  `access_token_expires_at` datetime DEFAULT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'active',
  `last_error` text DEFAULT NULL,
  `last_sync_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  UNIQUE KEY `uq_google_calendar_connection_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `google_calendar_credentials` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `user_id` int(11) NOT NULL,
  `client_id_encrypted` text NOT NULL,
  `client_secret_encrypted` text NOT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  UNIQUE KEY `uq_google_calendar_credentials_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `google_calendar_events` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `source_id` int(11) NOT NULL,
  `google_event_id` varchar(512) NOT NULL,
  `crm_event_public_id` varchar(64) DEFAULT NULL,
  `recurring_event_id` varchar(512) DEFAULT NULL,
  `etag` varchar(255) DEFAULT NULL,
  `google_updated_at` datetime DEFAULT NULL,
  `is_all_day` int(11) NOT NULL DEFAULT 0,
  `all_day_start` date DEFAULT NULL,
  `all_day_end` date DEFAULT NULL,
  `last_synced_at` datetime DEFAULT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'active',
  `last_error` text DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  UNIQUE KEY `uq_google_calendar_event` (`source_id`,`google_event_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `google_calendar_sources` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `connection_id` int(11) NOT NULL,
  `calendar_id` varchar(512) NOT NULL,
  `summary` varchar(255) DEFAULT NULL,
  `timezone` varchar(128) DEFAULT NULL,
  `direction` varchar(32) NOT NULL DEFAULT 'google_to_crm',
  `is_enabled` int(11) NOT NULL DEFAULT 1,
  `is_primary` int(11) NOT NULL DEFAULT 0,
  `sync_token` text DEFAULT NULL,
  `watch_channel_id` varchar(128) DEFAULT NULL,
  `watch_resource_id` varchar(255) DEFAULT NULL,
  `watch_expiration` bigint(20) DEFAULT NULL,
  `last_sync_at` datetime DEFAULT NULL,
  `last_error` text DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `watch_token_encrypted` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  UNIQUE KEY `uq_google_calendar_source` (`connection_id`,`calendar_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `holidays` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `calendar_id` int(11) DEFAULT NULL,
  `holiday_date` date DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_holidays_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `idea_ai_iterations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `idea_id` int(11) NOT NULL,
  `iteration` int(11) NOT NULL DEFAULT 1,
  `type` varchar(32) NOT NULL DEFAULT 'analyze',
  `request_payload` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`request_payload`)),
  `response_payload` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`response_payload`)),
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_idea_ai_iterations_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `idea_analyses` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `idea_id` int(11) NOT NULL,
  `analysis_type` varchar(64) NOT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'pending',
  `input_snapshot_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`input_snapshot_json`)),
  `result_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`result_json`)),
  `input_hash` varchar(64) DEFAULT NULL,
  `prompt_version` varchar(32) DEFAULT NULL,
  `schema_version` varchar(32) DEFAULT NULL,
  `result_text` text DEFAULT NULL,
  `confidence` varchar(32) DEFAULT NULL,
  `error_message` text DEFAULT NULL,
  `attempts` int(11) NOT NULL DEFAULT 1,
  `started_at` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_idea_analyses_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `idea_analysis_steps` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `idea_id` int(11) NOT NULL,
  `step_key` varchar(64) NOT NULL,
  `step_order` int(11) NOT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'pending',
  `input_snapshot_json` longtext DEFAULT NULL,
  `result_json` longtext DEFAULT NULL,
  `result_text` longtext DEFAULT NULL,
  `error_message` text DEFAULT NULL,
  `attempts` int(11) NOT NULL DEFAULT 0,
  `started_at` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `pipeline` varchar(32) NOT NULL DEFAULT 'mcp',
  PRIMARY KEY (`id`),
  KEY `idx_idea_pipeline` (`idea_id`,`pipeline`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `idea_answers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `idea_id` int(11) NOT NULL,
  `question_id` int(11) NOT NULL,
  `answer_text` text DEFAULT NULL,
  `selected_option_key` text DEFAULT NULL,
  `selected_option_label` text DEFAULT NULL,
  `selected_options_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`selected_options_json`)),
  `is_custom` tinyint(4) NOT NULL DEFAULT 0,
  `is_unknown` tinyint(4) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_idea_answers_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `idea_final_recommendations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `idea_id` int(11) NOT NULL,
  `status` varchar(30) DEFAULT NULL,
  `status_label` varchar(200) DEFAULT NULL,
  `recommendation_score` decimal(5,2) DEFAULT NULL,
  `ai_recommendation_score` decimal(5,2) DEFAULT NULL,
  `calculated_recommendation_score` decimal(5,2) DEFAULT NULL,
  `potential_score` decimal(5,2) DEFAULT NULL,
  `feasibility_score` decimal(5,2) DEFAULT NULL,
  `risk_score` decimal(5,2) DEFAULT NULL,
  `data_completeness_score` decimal(5,2) DEFAULT NULL,
  `plan_quality_score` decimal(5,2) DEFAULT NULL,
  `blocker_score` decimal(5,2) DEFAULT NULL,
  `confidence_score` decimal(5,2) DEFAULT NULL,
  `recommendation_json` mediumtext DEFAULT NULL,
  `ai_request_json` mediumtext DEFAULT NULL,
  `ai_response_json` mediumtext DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `idea_id` (`idea_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `idea_implementation_plans` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `idea_id` int(11) NOT NULL,
  `plan_json` mediumtext DEFAULT NULL,
  `summary` text DEFAULT NULL,
  `planning_horizon` varchar(50) DEFAULT NULL,
  `plan_type` varchar(20) DEFAULT NULL,
  `confidence_score` decimal(3,2) DEFAULT NULL,
  `ai_request_json` mediumtext DEFAULT NULL,
  `ai_response_json` mediumtext DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `idea_id` (`idea_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `idea_pitfalls_reports` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `idea_id` int(11) NOT NULL,
  `overall_hidden_complexity` varchar(20) DEFAULT NULL,
  `overall_summary` text DEFAULT NULL,
  `pitfalls_json` mediumtext DEFAULT NULL,
  `data_confidence` decimal(3,2) DEFAULT NULL,
  `ai_request_json` mediumtext DEFAULT NULL,
  `ai_response_json` mediumtext DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `idea_id` (`idea_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `idea_potential_scores` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `idea_id` int(11) NOT NULL,
  `potential_json` mediumtext DEFAULT NULL,
  `potential_score` decimal(5,2) DEFAULT NULL,
  `potential_level` varchar(20) DEFAULT NULL,
  `confidence_score` decimal(3,2) DEFAULT NULL,
  `completeness_score` decimal(3,2) DEFAULT NULL,
  `calculation_type` varchar(50) DEFAULT NULL,
  `verdict` text DEFAULT NULL,
  `ai_request_json` mediumtext DEFAULT NULL,
  `ai_response_json` mediumtext DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `idea_id` (`idea_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `idea_question_cycles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `idea_id` int(11) NOT NULL,
  `cycle_number` int(11) NOT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'pending',
  `input_snapshot_json` longtext DEFAULT NULL,
  `ai_response_json` longtext DEFAULT NULL,
  `summary_for_user` text DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `completed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `idea_questions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `idea_id` int(11) NOT NULL,
  `cycle_id` int(11) NOT NULL DEFAULT 1,
  `question_text` text NOT NULL,
  `reason` text DEFAULT NULL,
  `question_type` varchar(32) NOT NULL DEFAULT 'single_choice',
  `options_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`options_json`)),
  `allow_custom` tinyint(4) NOT NULL DEFAULT 1,
  `allow_unknown` tinyint(4) NOT NULL DEFAULT 1,
  `required` tinyint(4) NOT NULL DEFAULT 1,
  `dimension` text DEFAULT NULL,
  `impact` varchar(32) DEFAULT 'medium',
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `is_active` tinyint(4) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_idea_questions_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `idea_refined_cards` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `idea_id` int(11) NOT NULL,
  `profile_json` mediumtext DEFAULT NULL,
  `summary` text DEFAULT NULL,
  `idea_type` varchar(50) DEFAULT NULL,
  `specificity_level` varchar(20) DEFAULT NULL,
  `completeness_score` decimal(3,2) DEFAULT NULL,
  `confidence_score` decimal(3,2) DEFAULT NULL,
  `next_action` varchar(50) DEFAULT NULL,
  `ai_request_json` mediumtext DEFAULT NULL,
  `ai_response_json` mediumtext DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `idea_id` (`idea_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `idea_risk_reports` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `idea_id` int(11) NOT NULL,
  `risk_report_json` mediumtext DEFAULT NULL,
  `overall_risk_score` decimal(5,2) DEFAULT NULL,
  `overall_risk_level` varchar(20) DEFAULT NULL,
  `critical_risks_count` int(11) DEFAULT 0,
  `high_risks_count` int(11) DEFAULT 0,
  `medium_risks_count` int(11) DEFAULT 0,
  `low_risks_count` int(11) DEFAULT 0,
  `confidence_score` decimal(3,2) DEFAULT NULL,
  `ai_request_json` mediumtext DEFAULT NULL,
  `ai_response_json` mediumtext DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `idea_id` (`idea_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `idea_suggested_tasks` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `idea_id` int(11) NOT NULL,
  `tasks_json` mediumtext DEFAULT NULL,
  `summary` text DEFAULT NULL,
  `ai_request_json` mediumtext DEFAULT NULL,
  `ai_response_json` mediumtext DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `idea_id` (`idea_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `idea_task_drafts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `idea_id` int(11) NOT NULL,
  `parent_id` int(11) DEFAULT NULL,
  `crm_task_id` int(11) DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `type` varchar(64) DEFAULT NULL,
  `stage` varchar(64) DEFAULT NULL,
  `priority` varchar(32) DEFAULT 'normal',
  `acceptance_criteria_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`acceptance_criteria_json`)),
  `dependencies_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`dependencies_json`)),
  `estimated_duration` varchar(128) DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `is_selected` tinyint(4) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_idea_task_drafts_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `idea_understanding_cards` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `idea_id` int(11) NOT NULL,
  `profile_json` mediumtext DEFAULT NULL,
  `summary` text DEFAULT NULL,
  `idea_type` varchar(50) DEFAULT NULL,
  `specificity_level` varchar(20) DEFAULT NULL,
  `completeness_score` decimal(3,2) DEFAULT NULL,
  `confidence_score` decimal(3,2) DEFAULT NULL,
  `next_action` varchar(50) DEFAULT NULL,
  `ai_request_json` mediumtext DEFAULT NULL,
  `ai_response_json` mediumtext DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `idea_id` (`idea_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `idea_votes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `idea_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_idea_vote` (`idea_id`,`user_id`),
  KEY `idx_idea_votes_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `ideas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `goal` text DEFAULT NULL,
  `author_user_id` int(11) NOT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'new',
  `category` varchar(64) DEFAULT NULL,
  `region` varchar(190) DEFAULT NULL,
  `visibility` varchar(16) NOT NULL DEFAULT 'public',
  `target_date` date DEFAULT NULL,
  `type` varchar(64) DEFAULT NULL,
  `domain` varchar(128) DEFAULT NULL,
  `maturity` varchar(64) DEFAULT NULL,
  `known_facts_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`known_facts_json`)),
  `unknowns_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`unknowns_json`)),
  `assumptions_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`assumptions_json`)),
  `coverage_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`coverage_json`)),
  `vote_count` int(11) NOT NULL DEFAULT 0,
  `comment_count` int(11) NOT NULL DEFAULT 0,
  `ai_analysis` text DEFAULT NULL,
  `ai_analysis_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `prompt_version` text DEFAULT NULL,
  `schema_version` text DEFAULT NULL,
  `source_context_json` text DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  `row_version` int(10) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_ideas_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `idempotency_keys` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `key_hash` varchar(255) DEFAULT NULL,
  `route` varchar(255) DEFAULT NULL,
  `response_payload` text DEFAULT NULL,
  `actor_public_id` varchar(64) DEFAULT NULL,
  `organization_public_id` varchar(64) DEFAULT NULL,
  `request_hash` varchar(255) DEFAULT NULL,
  `status` varchar(16) NOT NULL DEFAULT 'completed',
  `completed_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  UNIQUE KEY `uq_idempotency_keys_key_hash` (`key_hash`),
  KEY `idx_idempotency_keys_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `impersonation_audit` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `admin_user_id` int(11) DEFAULT NULL,
  `target_user_id` int(11) DEFAULT NULL,
  `reason` text DEFAULT NULL,
  `started_at` datetime DEFAULT NULL,
  `ended_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `import_jobs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `type` varchar(64) DEFAULT NULL,
  `status` varchar(32) DEFAULT NULL,
  `payload` text DEFAULT NULL,
  `result` text DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `attempts` int(11) NOT NULL DEFAULT 0,
  `next_run_at` datetime DEFAULT NULL,
  `locked_at` datetime DEFAULT NULL,
  `started_at` datetime DEFAULT NULL,
  `finished_at` datetime DEFAULT NULL,
  `last_error` text DEFAULT NULL,
  `dead_letter` int(11) NOT NULL DEFAULT 0,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_import_jobs_queue_runnable` (`status`,`dead_letter`,`next_run_at`,`locked_at`,`created_at`),
  KEY `idx_import_jobs_attempts` (`attempts`,`updated_at`),
  KEY `idx_import_jobs_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `install_state` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `installed_at` datetime DEFAULT NULL,
  `version` varchar(20) DEFAULT NULL,
  `payload` text DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `intake_item_activities` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `intake_item_id` bigint(20) unsigned NOT NULL,
  `actor_user_id` bigint(20) unsigned DEFAULT NULL,
  `event_type` varchar(64) NOT NULL,
  `field_name` varchar(128) DEFAULT NULL,
  `old_value` text DEFAULT NULL,
  `new_value` text DEFAULT NULL,
  `comment` text DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_intake_item_activities_public_id` (`public_id`),
  KEY `idx_intake_item_activities_item_created` (`intake_item_id`,`created_at`),
  KEY `idx_intake_item_activities_actor_created` (`actor_user_id`,`created_at`),
  KEY `idx_intake_item_activities_type_created` (`event_type`,`created_at`),
  KEY `idx_intake_item_activities_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `intake_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `project_id` bigint(20) unsigned DEFAULT NULL,
  `client_id` bigint(20) unsigned DEFAULT NULL,
  `contact_id` bigint(20) unsigned DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'pending',
  `priority_code` varchar(64) DEFAULT NULL,
  `source_type` varchar(64) NOT NULL DEFAULT 'manual',
  `source_ref` varchar(255) DEFAULT NULL,
  `source_email` varchar(255) DEFAULT NULL,
  `external_source` varchar(255) DEFAULT NULL,
  `external_id` varchar(255) DEFAULT NULL,
  `extra_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`extra_json`)),
  `due_at` datetime DEFAULT NULL,
  `snoozed_until` datetime DEFAULT NULL,
  `assignee_user_id` bigint(20) unsigned DEFAULT NULL,
  `creator_user_id` bigint(20) unsigned NOT NULL,
  `accepted_task_id` bigint(20) unsigned DEFAULT NULL,
  `duplicate_intake_item_id` bigint(20) unsigned DEFAULT NULL,
  `duplicate_task_id` bigint(20) unsigned DEFAULT NULL,
  `resolution_note` text DEFAULT NULL,
  `resolved_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `resolved_at` datetime DEFAULT NULL,
  `row_version` int(11) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_intake_items_public_id` (`public_id`),
  KEY `idx_intake_items_status` (`status`),
  KEY `idx_intake_items_project_status` (`project_id`,`status`),
  KEY `idx_intake_items_client_status` (`client_id`,`status`),
  KEY `idx_intake_items_assignee_status` (`assignee_user_id`,`status`),
  KEY `idx_intake_items_creator_status` (`creator_user_id`,`status`),
  KEY `idx_intake_items_snoozed_until` (`snoozed_until`),
  KEY `idx_intake_items_due_at` (`due_at`),
  KEY `idx_intake_items_created_at` (`created_at`),
  KEY `idx_intake_items_updated_at` (`updated_at`),
  KEY `idx_intake_items_deleted_at` (`deleted_at`),
  KEY `idx_intake_items_external` (`external_source`,`external_id`),
  KEY `idx_intake_items_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `invitations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `email` varchar(190) DEFAULT NULL,
  `invited_by_user_id` int(11) DEFAULT NULL,
  `token_hash` varchar(255) DEFAULT NULL,
  `expires_at` datetime DEFAULT NULL,
  `accepted_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  `role_code` varchar(32) DEFAULT NULL,
  `revoked_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_invitations_organization_status` (`organization_id`,`accepted_at`,`revoked_at`),
  KEY `idx_invitations_token_hash` (`token_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `knowledge_comments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `page_id` int(11) NOT NULL,
  `parent_id` int(11) DEFAULT NULL,
  `user_id` int(11) NOT NULL,
  `body` text NOT NULL,
  `resolved_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `source_type` varchar(64) DEFAULT NULL,
  `source_id` varchar(255) DEFAULT NULL,
  `source_author_name` varchar(255) DEFAULT NULL,
  `source_created_at` datetime DEFAULT NULL,
  `anchor_text` varchar(500) DEFAULT NULL,
  `anchor_path` varchar(500) DEFAULT NULL,
  `is_inline` tinyint(1) NOT NULL DEFAULT 0,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_knowledge_comments_page` (`page_id`,`created_at`),
  KEY `idx_knowledge_comments_parent` (`parent_id`),
  KEY `idx_knowledge_comments_source` (`source_type`,`source_id`),
  KEY `idx_knowledge_comments_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `knowledge_comment_sources` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `organization_id` bigint(20) unsigned NOT NULL,
  `page_id` bigint(20) unsigned NOT NULL,
  `source_type` varchar(64) NOT NULL,
  `source_id` varchar(255) NOT NULL,
  `comment_id` bigint(20) unsigned NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_kb_comment_source` (`organization_id`,`page_id`,`source_type`,`source_id`),
  UNIQUE KEY `uq_kb_comment_source_comment` (`comment_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `knowledge_drafts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `page_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `title` varchar(255) DEFAULT NULL,
  `content_html` text DEFAULT NULL,
  `content_text` text DEFAULT NULL,
  `content_json` text DEFAULT NULL,
  `base_row_version` int(11) DEFAULT 1,
  `autosaved_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_knowledge_drafts_page_user` (`page_id`,`user_id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_knowledge_drafts_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `knowledge_entity_links` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `page_id` int(11) NOT NULL,
  `entity_type` varchar(64) DEFAULT NULL,
  `entity_public_id` varchar(64) DEFAULT NULL,
  `relation_type` varchar(64) DEFAULT 'related',
  `created_by_user_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  UNIQUE KEY `uq_knowledge_links_page_entity` (`page_id`,`entity_type`,`entity_public_id`),
  KEY `idx_knowledge_links_entity` (`entity_type`,`entity_public_id`),
  KEY `idx_knowledge_entity_links_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `knowledge_page_permissions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `page_id` int(11) NOT NULL,
  `subject_type` varchar(32) DEFAULT NULL,
  `subject_id` int(11) DEFAULT NULL,
  `access_level` varchar(32) DEFAULT NULL,
  `created_by_user_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_knowledge_page_permissions_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `knowledge_page_properties` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `page_id` bigint(20) unsigned NOT NULL,
  `property_key` varchar(190) NOT NULL,
  `property_value` longtext DEFAULT NULL,
  `property_type` varchar(32) NOT NULL DEFAULT 'string',
  `source_type` varchar(64) DEFAULT NULL,
  `source_id` varchar(255) DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_knowledge_page_property` (`page_id`,`property_key`),
  KEY `idx_knowledge_page_properties_source` (`source_type`,`source_id`),
  KEY `idx_knowledge_page_properties_key` (`property_key`),
  KEY `idx_knowledge_page_properties_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `knowledge_page_versions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `page_id` bigint(20) unsigned NOT NULL,
  `page_public_id` varchar(64) NOT NULL,
  `version_number` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `content` longtext DEFAULT NULL,
  `content_text` longtext DEFAULT NULL,
  `summary` text DEFAULT NULL,
  `visibility` varchar(32) DEFAULT NULL,
  `status` varchar(32) DEFAULT NULL,
  `tags_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`tags_json`)),
  `links_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`links_json`)),
  `meta_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`meta_json`)),
  `change_type` varchar(64) NOT NULL DEFAULT 'update',
  `change_note` varchar(1000) DEFAULT NULL,
  `restored_from_version_number` int(11) DEFAULT NULL,
  `restored_from_version_public_id` varchar(64) DEFAULT NULL,
  `created_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `created_by_actor_type` varchar(32) NOT NULL DEFAULT 'user',
  `created_by_display_name` varchar(255) DEFAULT NULL,
  `request_id` varchar(128) DEFAULT NULL,
  `source_type` varchar(64) DEFAULT NULL,
  `source_ref` varchar(255) DEFAULT NULL,
  `content_hash` char(64) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_knowledge_page_versions_public_id` (`public_id`),
  UNIQUE KEY `uq_knowledge_page_versions_page_number` (`page_id`,`version_number`),
  KEY `idx_knowledge_page_versions_page_created` (`page_id`,`created_at`),
  KEY `idx_knowledge_page_versions_page_public_created` (`page_public_id`,`created_at`),
  KEY `idx_knowledge_page_versions_created_by` (`created_by_user_id`,`created_at`),
  KEY `idx_knowledge_page_versions_change_type` (`change_type`,`created_at`),
  KEY `idx_knowledge_page_versions_hash` (`content_hash`),
  KEY `idx_knowledge_page_versions_deleted_at` (`deleted_at`),
  KEY `idx_knowledge_page_versions_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `knowledge_page_views` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `page_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `source` varchar(32) DEFAULT 'direct',
  `viewed_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_knowledge_views_page` (`page_id`,`viewed_at`),
  KEY `idx_knowledge_page_views_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `knowledge_pages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `space_id` int(11) NOT NULL,
  `parent_id` int(11) DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `slug` varchar(190) DEFAULT NULL,
  `page_type` varchar(64) DEFAULT 'article',
  `status` varchar(32) DEFAULT 'draft',
  `content_html` text DEFAULT NULL,
  `content_text` text DEFAULT NULL,
  `content_json` text DEFAULT NULL,
  `excerpt` text DEFAULT NULL,
  `owner_user_id` int(11) DEFAULT NULL,
  `last_editor_user_id` int(11) DEFAULT NULL,
  `published_by_user_id` int(11) DEFAULT NULL,
  `published_at` datetime DEFAULT NULL,
  `review_due_at` datetime DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `review_status` varchar(32) DEFAULT NULL,
  `reviewer_user_id` int(11) DEFAULT NULL,
  `sort_order` int(11) DEFAULT 0,
  `path` varchar(2048) DEFAULT NULL,
  `depth` int(11) DEFAULT 0,
  `children_count` int(11) DEFAULT 0,
  `comments_count` int(11) DEFAULT 0,
  `attachments_count` int(11) DEFAULT 0,
  `views_count` int(11) DEFAULT 0,
  `client_visible` tinyint(1) NOT NULL DEFAULT 0,
  `likes_count` int(11) DEFAULT 0,
  `row_version` int(11) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `source_type` varchar(64) DEFAULT NULL,
  `source_id` varchar(255) DEFAULT NULL,
  `source_url` varchar(2048) DEFAULT NULL,
  `source_payload_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`source_payload_json`)),
  `locked_at` datetime DEFAULT NULL,
  `locked_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `lock_reason` varchar(1000) DEFAULT NULL,
  `last_version_number` int(11) NOT NULL DEFAULT 0,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_knowledge_pages_space_parent_sort` (`space_id`,`parent_id`,`sort_order`),
  KEY `idx_knowledge_pages_space_status_updated` (`space_id`,`status`,`updated_at`),
  KEY `idx_knowledge_pages_parent` (`parent_id`),
  KEY `idx_knowledge_pages_owner` (`owner_user_id`),
  KEY `idx_knowledge_pages_review_due` (`review_due_at`),
  KEY `idx_knowledge_pages_type` (`page_type`),
  KEY `idx_knowledge_pages_source` (`source_type`,`source_id`),
  KEY `idx_knowledge_pages_organization` (`organization_id`),
  FULLTEXT KEY `ft_knowledge_pages_title_text` (`title`,`content_text`),
  FULLTEXT KEY `ft_search` (`title`,`content_text`),
  FULLTEXT KEY `ft_knowledge_pages_search` (`title`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `knowledge_search_index` (
  `page_id` int(11) NOT NULL,
  `space_id` int(11) NOT NULL,
  `title` varchar(255) DEFAULT NULL,
  `content_text` text DEFAULT NULL,
  `tags_text` text DEFAULT NULL,
  `entity_text` text DEFAULT NULL,
  `status` varchar(32) DEFAULT NULL,
  `page_type` varchar(64) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`page_id`),
  KEY `idx_knowledge_search_space_status_updated` (`space_id`,`status`,`updated_at`),
  KEY `idx_knowledge_search_page_type` (`page_type`),
  KEY `idx_knowledge_search_index_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `knowledge_search_queries` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `query` varchar(255) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `results_count` int(11) DEFAULT 0,
  `clicked_page_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_knowledge_search_queries_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `knowledge_space_permissions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `space_id` int(11) NOT NULL,
  `subject_type` varchar(32) DEFAULT NULL,
  `subject_id` int(11) DEFAULT NULL,
  `access_level` varchar(32) DEFAULT NULL,
  `created_by_user_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_knowledge_space_permissions_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `knowledge_spaces` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `slug` varchar(160) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `icon` varchar(64) DEFAULT NULL,
  `color` varchar(32) DEFAULT NULL,
  `owner_user_id` int(11) DEFAULT NULL,
  `visibility` varchar(32) DEFAULT 'public',
  `default_access_level` varchar(32) DEFAULT 'view',
  `tree_version` int(11) DEFAULT 1,
  `content_version` int(11) DEFAULT 1,
  `permissions_version` int(11) DEFAULT 1,
  `sort_order` int(11) DEFAULT 0,
  `is_system` int(11) DEFAULT 0,
  `is_archived` int(11) DEFAULT 0,
  `row_version` int(11) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `source_type` varchar(64) DEFAULT NULL,
  `source_id` varchar(255) DEFAULT NULL,
  `source_url` varchar(2048) DEFAULT NULL,
  `source_payload_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`source_payload_json`)),
  `parent_id` int(11) DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  UNIQUE KEY `slug` (`slug`),
  KEY `idx_knowledge_spaces_archived_sort` (`is_archived`,`sort_order`),
  KEY `idx_knowledge_spaces_owner` (`owner_user_id`),
  KEY `idx_knowledge_spaces_parent` (`parent_id`),
  KEY `idx_knowledge_spaces_source` (`source_type`,`source_id`),
  KEY `idx_knowledge_spaces_deleted` (`deleted_at`),
  KEY `idx_knowledge_spaces_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `knowledge_templates` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `page_type` varchar(64) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `content_html` text DEFAULT NULL,
  `content_json` text DEFAULT NULL,
  `is_system` int(11) DEFAULT 0,
  `is_active` int(11) DEFAULT 1,
  `created_by_user_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `space_id` int(11) DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_knowledge_templates_type_active` (`page_type`,`is_active`),
  KEY `idx_knowledge_templates_space_id` (`space_id`),
  KEY `idx_knowledge_templates_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `mentions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `entity_type` varchar(64) DEFAULT NULL,
  `entity_public_id` varchar(64) DEFAULT NULL,
  `mentioned_user_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_mentions_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `migrations` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `migration_key` varchar(191) DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `applied_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `migration_key` (`migration_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `milestones` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `project_id` int(11) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `due_at` datetime DEFAULT NULL,
  `status` varchar(32) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  `row_version` int(10) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_milestones_project` (`project_id`),
  KEY `idx_milestones_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `module_event_journal` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `module_name` varchar(190) NOT NULL,
  `organization_id` int(11) NOT NULL,
  `operation_id` char(32) NOT NULL,
  `entity_type` varchar(16) NOT NULL,
  `entity_public_id` varchar(64) NOT NULL,
  `kind` varchar(16) NOT NULL,
  `action_key` varchar(64) NOT NULL,
  `old_assignee_id` int(11) DEFAULT NULL,
  `new_assignee_id` int(11) DEFAULT NULL,
  `assignment_version` int(10) unsigned NOT NULL DEFAULT 0,
  `actor_id` int(11) DEFAULT NULL,
  `author_id` int(11) DEFAULT NULL,
  `comment_public_id` varchar(64) DEFAULT NULL,
  `changed_fields` text DEFAULT NULL,
  `role_snapshot` text DEFAULT NULL,
  `origin` varchar(32) NOT NULL DEFAULT 'web',
  `occurred_at` datetime(6) NOT NULL,
  `state` varchar(16) NOT NULL DEFAULT 'pending',
  `transferred_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_module_event_fact` (`module_name`,`organization_id`,`entity_type`,`entity_public_id`,`kind`,`action_key`),
  KEY `idx_module_event_scan` (`module_name`,`organization_id`,`state`,`occurred_at`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `module_role_versions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `organization_id` int(11) NOT NULL,
  `scope` varchar(16) NOT NULL,
  `scope_key` varchar(64) NOT NULL,
  `role` varchar(32) NOT NULL,
  `user_id` int(11) NOT NULL DEFAULT 0,
  `version` bigint(20) unsigned NOT NULL DEFAULT 0,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_module_role_version` (`organization_id`,`scope`,`scope_key`,`role`,`user_id`),
  KEY `idx_module_role_version_scope` (`organization_id`,`scope`,`scope_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `task_assignment_versions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `organization_id` int(11) NOT NULL,
  `task_public_id` varchar(64) NOT NULL,
  `version` bigint(20) unsigned NOT NULL DEFAULT 1,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_task_assignment_version` (`organization_id`,`task_public_id`),
  KEY `idx_task_assignment_versions_task` (`task_public_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `module_api_quota_usage` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `account_key` char(64) NOT NULL,
  `scope_key` varchar(190) NOT NULL,
  `bucket` varchar(16) NOT NULL,
  `used_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_module_quota_scan` (`account_key`,`bucket`,`used_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `module_audit_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `module_name` varchar(190) NOT NULL,
  `event_type` varchar(190) NOT NULL,
  `event_name` varchar(190) NOT NULL,
  `details` varchar(190) DEFAULT NULL,
  `ip_address` varchar(190) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_module_audit_module` (`module_name`),
  KEY `idx_module_audit_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `module_deprecations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `module_name` varchar(190) NOT NULL,
  `message` varchar(190) NOT NULL,
  `since_version` varchar(190) DEFAULT NULL,
  `replacement` varchar(190) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_module_deprecations_module` (`module_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `module_errors` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `module_name` varchar(190) NOT NULL,
  `context` varchar(190) NOT NULL,
  `error_code` varchar(190) DEFAULT NULL,
  `error_message` varchar(190) NOT NULL,
  `stack_trace` varchar(190) DEFAULT NULL,
  `request_id` varchar(190) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_module_errors_module` (`module_name`),
  KEY `idx_module_errors_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `module_jobs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `module_name` varchar(190) NOT NULL,
  `job_name` varchar(190) NOT NULL,
  `payload` varchar(190) NOT NULL,
  `status` varchar(190) NOT NULL DEFAULT 'pending',
  `attempts` int(11) NOT NULL DEFAULT 0,
  `max_attempts` int(11) NOT NULL DEFAULT 3,
  `delay_until` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `completed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_module_jobs_status` (`status`,`created_at`),
  KEY `idx_module_jobs_module` (`module_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `module_job_contexts` (
  `job_id` int(11) NOT NULL,
  `module_name` varchar(190) NOT NULL,
  `organization_id` int(11) NOT NULL,
  `organization_public_id` varchar(64) DEFAULT NULL,
  `actor_public_id` varchar(64) DEFAULT NULL,
  `source` varchar(32) NOT NULL,
  `correlation_id` varchar(64) NOT NULL,
  `idempotency_key` varchar(190) DEFAULT NULL,
  `payload_json` longtext NOT NULL,
  `last_error` longtext DEFAULT NULL,
  `claimed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`job_id`),
  UNIQUE KEY `idx_module_job_scope_key` (`module_name`,`organization_id`,`idempotency_key`),
  KEY `idx_module_job_scope` (`organization_id`,`job_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `connector_credentials` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `module_name` varchar(190) NOT NULL,
  `organization_id` int(11) NOT NULL,
  `key_name` varchar(64) NOT NULL,
  `encrypted_value` longtext NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_connector_cred_unique` (`module_name`,`organization_id`,`key_name`),
  KEY `idx_connector_cred_org` (`organization_id`,`module_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `connector_idempotency` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `module_name` varchar(190) NOT NULL,
  `organization_id` int(11) NOT NULL,
  `source` varchar(64) NOT NULL,
  `idempotency_key` varchar(190) NOT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'processing',
  `request_hash` varchar(64) DEFAULT NULL,
  `response_code` int(11) NOT NULL DEFAULT 200,
  `response_payload` longtext DEFAULT NULL,
  `resource_type` varchar(64) DEFAULT NULL,
  `resource_public_id` varchar(64) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `expires_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_connector_idemp_unique` (`module_name`,`organization_id`,`source`,`idempotency_key`),
  KEY `idx_connector_idemp_org` (`organization_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `module_migrations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `module_name` varchar(190) NOT NULL,
  `migration_name` varchar(190) NOT NULL,
  `applied_at` datetime NOT NULL DEFAULT current_timestamp(),
  `batch` int(11) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_module_migrations_unique` (`module_name`,`migration_name`),
  KEY `idx_module_migrations_module` (`module_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `module_registry` (
  `module_name` varchar(190) NOT NULL,
  `vendor` varchar(190) NOT NULL,
  `version` varchar(190) NOT NULL,
  `is_active` int(11) NOT NULL DEFAULT 0,
  `installed_at` datetime NOT NULL DEFAULT current_timestamp(),
  `activated_at` datetime DEFAULT NULL,
  `config` longtext NOT NULL,
  PRIMARY KEY (`module_name`),
  UNIQUE KEY `idx_module_registry_name` (`module_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `module_scheduled_tasks` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `module_name` varchar(190) NOT NULL,
  `task_name` varchar(190) NOT NULL,
  `description` varchar(190) DEFAULT NULL,
  `schedule` varchar(190) NOT NULL,
  `handler_class` varchar(190) NOT NULL,
  `handler_method` varchar(190) NOT NULL,
  `enabled` int(11) NOT NULL DEFAULT 1,
  `timeout` int(11) NOT NULL DEFAULT 300,
  `overlap_allowed` int(11) NOT NULL DEFAULT 0,
  `last_run_at` datetime DEFAULT NULL,
  `next_run_at` datetime NOT NULL,
  `last_status` varchar(190) DEFAULT NULL,
  `last_error` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_scheduled_tasks_module_task` (`module_name`,`task_name`),
  KEY `idx_scheduled_tasks_next` (`next_run_at`,`enabled`),
  KEY `idx_scheduled_tasks_module` (`module_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `module_task_executions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `module_name` varchar(190) NOT NULL,
  `task_name` varchar(190) NOT NULL,
  `started_at` datetime NOT NULL DEFAULT current_timestamp(),
  `finished_at` datetime DEFAULT NULL,
  `duration_ms` int(11) DEFAULT NULL,
  `status` varchar(190) NOT NULL,
  `output` text DEFAULT NULL,
  `error_message` text DEFAULT NULL,
  `error_trace` text DEFAULT NULL,
  `memory_peak_mb` int(11) DEFAULT NULL,
  `pid` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_task_executions_module` (`module_name`,`task_name`,`started_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `module_webhooks` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `module_name` varchar(190) NOT NULL,
  `event_name` varchar(190) NOT NULL,
  `url` varchar(190) NOT NULL,
  `secret` varchar(190) DEFAULT NULL,
  `is_active` int(11) NOT NULL DEFAULT 1,
  `headers` varchar(190) DEFAULT NULL,
  `retry_count` int(11) NOT NULL DEFAULT 3,
  `timeout` int(11) NOT NULL DEFAULT 30,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_module_webhooks_module` (`module_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `notification_push_queue` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `user_id` int(11) NOT NULL,
  `notification_public_id` varchar(64) DEFAULT NULL,
  `payload_json` text NOT NULL,
  `status` varchar(32) NOT NULL,
  `attempts` int(11) NOT NULL DEFAULT 0,
  `next_run_at` datetime DEFAULT NULL,
  `locked_at` datetime DEFAULT NULL,
  `last_error` text DEFAULT NULL,
  `dead_letter` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_push_queue_runnable` (`status`,`dead_letter`,`next_run_at`,`locked_at`,`created_at`),
  KEY `idx_push_queue_user_created` (`user_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `notification_push_subscriptions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `endpoint` text DEFAULT NULL,
  `p256dh` varchar(1024) DEFAULT NULL,
  `auth` varchar(1024) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `device_label` varchar(255) DEFAULT NULL,
  `is_active` int(11) DEFAULT 1,
  `last_error` text DEFAULT NULL,
  `last_seen_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_notif_push_subscriptions_user_active` (`user_id`,`is_active`,`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `category` varchar(64) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `body` text DEFAULT NULL,
  `entity_type` varchar(64) DEFAULT NULL,
  `entity_public_id` varchar(64) DEFAULT NULL,
  `action_code` varchar(64) DEFAULT NULL,
  `actor_user_id` int(11) DEFAULT NULL,
  `actor_public_id` varchar(64) DEFAULT NULL,
  `actor_name` varchar(255) DEFAULT NULL,
  `link` varchar(1024) DEFAULT NULL,
  `payload_json` text DEFAULT NULL,
  `is_read` int(11) DEFAULT 0,
  `created_at` datetime DEFAULT NULL,
  `read_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_notifications_user_created` (`user_id`,`created_at`),
  KEY `idx_notifications_user_unread_created` (`user_id`,`is_read`,`created_at`),
  KEY `idx_notifications_user_category_unread` (`user_id`,`category`,`is_read`),
  KEY `idx_notifications_entity` (`entity_type`,`entity_public_id`),
  KEY `idx_notifications_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `organization_memberships` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `organization_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `role_code` varchar(32) NOT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_org_membership_org_user` (`organization_id`,`user_id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_org_membership_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `organizations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `slug` varchar(120) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `row_version` int(10) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `password_reset_tokens` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `token_hash` varchar(255) DEFAULT NULL,
  `expires_at` datetime DEFAULT NULL,
  `used_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `permissions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `code` varchar(128) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `priorities` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `code` varchar(64) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `weight` int(11) DEFAULT NULL,
  `color` varchar(32) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `project_module_links` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `module_id` bigint(20) unsigned NOT NULL,
  `title` varchar(255) NOT NULL,
  `url` varchar(2048) NOT NULL,
  `link_type` varchar(64) NOT NULL DEFAULT 'other',
  `created_by_user_id` bigint(20) unsigned NOT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 65535,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_project_module_links_public_id` (`public_id`),
  KEY `idx_project_module_links_module_active` (`module_id`,`deleted_at`),
  KEY `idx_project_module_links_type` (`link_type`),
  KEY `idx_project_module_links_deleted_at` (`deleted_at`),
  KEY `idx_project_module_links_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `project_module_members` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `module_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `role_code` varchar(64) NOT NULL DEFAULT 'member',
  `added_by_user_id` bigint(20) unsigned NOT NULL,
  `added_at` datetime NOT NULL,
  `removed_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `removed_at` datetime DEFAULT NULL,
  `active_key` varchar(191) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_project_module_members_public_id` (`public_id`),
  UNIQUE KEY `uq_project_module_members_active_key` (`active_key`),
  KEY `idx_project_module_members_module_active` (`module_id`,`deleted_at`),
  KEY `idx_project_module_members_user_active` (`user_id`,`deleted_at`),
  KEY `idx_project_module_members_role` (`role_code`),
  KEY `idx_project_module_members_deleted_at` (`deleted_at`),
  KEY `idx_project_module_members_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `project_module_tasks` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `module_id` bigint(20) unsigned NOT NULL,
  `task_id` bigint(20) unsigned NOT NULL,
  `added_by_user_id` bigint(20) unsigned NOT NULL,
  `added_at` datetime NOT NULL,
  `removed_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `removed_at` datetime DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 65535,
  `active_key` varchar(191) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_project_module_tasks_public_id` (`public_id`),
  UNIQUE KEY `uq_project_module_tasks_active_key` (`active_key`),
  KEY `idx_project_module_tasks_module_active` (`module_id`,`deleted_at`),
  KEY `idx_project_module_tasks_task_active` (`task_id`,`deleted_at`),
  KEY `idx_project_module_tasks_added_by` (`added_by_user_id`,`added_at`),
  KEY `idx_project_module_tasks_deleted_at` (`deleted_at`),
  KEY `idx_project_module_tasks_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `project_modules` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `project_id` bigint(20) unsigned NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'planned',
  `lead_user_id` bigint(20) unsigned DEFAULT NULL,
  `start_at` datetime DEFAULT NULL,
  `target_at` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `color` varchar(32) DEFAULT NULL,
  `icon` varchar(64) DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 65535,
  `meta_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`meta_json`)),
  `progress_snapshot_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`progress_snapshot_json`)),
  `row_version` int(11) NOT NULL DEFAULT 1,
  `created_by_user_id` bigint(20) unsigned NOT NULL,
  `updated_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `archived_at` datetime DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_project_modules_public_id` (`public_id`),
  KEY `idx_project_modules_project_status` (`project_id`,`status`),
  KEY `idx_project_modules_project_sort` (`project_id`,`sort_order`),
  KEY `idx_project_modules_lead_status` (`lead_user_id`,`status`),
  KEY `idx_project_modules_target_at` (`target_at`),
  KEY `idx_project_modules_archived_at` (`archived_at`),
  KEY `idx_project_modules_deleted_at` (`deleted_at`),
  KEY `idx_project_modules_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `project_templates` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `payload` text DEFAULT NULL,
  `is_active` int(11) DEFAULT 1,
  `created_by_user_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_project_templates_created_by` (`created_by_user_id`),
  KEY `idx_project_templates_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `projects` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `verification_policy_json` text DEFAULT NULL,
  `status_code` varchar(64) DEFAULT NULL,
  `priority_code` varchar(64) DEFAULT NULL,
  `planned_start_date` date DEFAULT NULL,
  `planned_end_date` date DEFAULT NULL,
  `client_public_id` varchar(64) DEFAULT NULL,
  `manager_user_id` int(11) DEFAULT NULL,
  `team_public_id` varchar(64) DEFAULT NULL,
  `task_key_prefix` varchar(10) DEFAULT NULL,
  `task_key_prefix_locked` tinyint(1) NOT NULL DEFAULT 0,
  `archived_at` datetime DEFAULT NULL,
  `created_by_user_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `row_version` int(11) NOT NULL DEFAULT 1,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  UNIQUE KEY `uq_projects_task_key_prefix` (`task_key_prefix`),
  KEY `idx_projects_status` (`status_code`),
  KEY `idx_projects_updated_public` (`updated_at`,`public_id`),
  KEY `idx_projects_archived_updated` (`archived_at`,`updated_at`,`public_id`),
  KEY `idx_projects_creator_archived_updated` (`created_by_user_id`,`archived_at`,`updated_at`),
  KEY `idx_projects_manager_archived_updated` (`manager_user_id`,`archived_at`,`updated_at`),
  KEY `idx_projects_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `rate_card_assignments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `rate_card_id` bigint(20) unsigned NOT NULL,
  `scope_type` varchar(32) NOT NULL,
  `scope_ref` varchar(64) NOT NULL,
  `priority` int(11) NOT NULL DEFAULT 100,
  `effective_from` date NOT NULL,
  `effective_to` date DEFAULT NULL,
  `created_by_user_id` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rate_card_assign_public_id` (`public_id`),
  KEY `idx_rate_card_assign_scope` (`scope_type`,`scope_ref`,`deleted_at`),
  KEY `idx_rate_card_assign_card` (`rate_card_id`),
  KEY `idx_rate_card_assignments_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `rate_card_lines` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `rate_card_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `role_code` varchar(64) DEFAULT NULL,
  `activity_code` varchar(64) DEFAULT NULL,
  `cost_rate` decimal(12,2) DEFAULT NULL,
  `bill_rate` decimal(12,2) DEFAULT NULL,
  `payout_rate` decimal(12,2) DEFAULT NULL,
  `currency_code` varchar(8) DEFAULT NULL,
  `effective_from` date NOT NULL,
  `effective_to` date DEFAULT NULL,
  `note` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `row_version` int(11) NOT NULL DEFAULT 1,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rate_card_lines_public_id` (`public_id`),
  KEY `idx_rate_card_lines_card` (`rate_card_id`,`deleted_at`),
  KEY `idx_rate_card_lines_lookup` (`rate_card_id`,`user_id`,`activity_code`,`effective_from`),
  KEY `idx_rate_card_lines_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `rate_cards` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `currency_code` varchar(8) DEFAULT NULL,
  `is_default` tinyint(1) NOT NULL DEFAULT 0,
  `is_archived` tinyint(1) NOT NULL DEFAULT 0,
  `created_by_user_id` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `row_version` int(11) NOT NULL DEFAULT 1,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rate_cards_public_id` (`public_id`),
  KEY `idx_rate_cards_default` (`is_default`,`is_archived`),
  KEY `idx_rate_cards_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `rate_limits` (
  `key` varchar(64) NOT NULL,
  `attempts` text NOT NULL,
  `blocked_until` int(11) NOT NULL DEFAULT 0,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `attempts_count` int(11) NOT NULL DEFAULT 0,
  `window_start` int(11) NOT NULL DEFAULT 0,
  `expires_at` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`key`),
  KEY `idx_rate_limits_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `reactions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `entity_type` varchar(64) DEFAULT NULL,
  `entity_public_id` varchar(64) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `reaction` varchar(32) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_reactions_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `recurring_instances` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `rule_id` int(11) DEFAULT NULL,
  `entity_public_id` varchar(64) DEFAULT NULL,
  `generated_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `next_occurrence` datetime DEFAULT NULL,
  `processed_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_recurring_instances_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `recurring_rules` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `entity_type` varchar(64) DEFAULT NULL,
  `entity_public_id` varchar(64) DEFAULT NULL,
  `rrule` text DEFAULT NULL,
  `is_active` int(11) DEFAULT 1,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `last_processed_at` datetime DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  `generated_count` int(11) DEFAULT 0,
  `row_version` int(10) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_recurring_rules_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `recycle_bin` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `entity_type` varchar(64) DEFAULT NULL,
  `entity_public_id` varchar(64) DEFAULT NULL,
  `payload` text DEFAULT NULL,
  `deleted_by_user_id` int(11) DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `restored_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_recycle_bin_organization` (`organization_id`),
  KEY `idx_recycle_bin_organization_status` (`organization_id`,`restored_at`,`deleted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `reminders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `task_id` int(11) DEFAULT NULL,
  `remind_at` datetime DEFAULT NULL,
  `status` varchar(32) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_reminders_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `request_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `request_id` varchar(64) DEFAULT NULL,
  `correlation_id` varchar(64) DEFAULT NULL,
  `user_public_id` varchar(64) DEFAULT NULL,
  `route` varchar(255) DEFAULT NULL,
  `method` varchar(16) DEFAULT NULL,
  `status_code` int(11) DEFAULT NULL,
  `result_code` varchar(64) DEFAULT NULL,
  `duration_ms` int(11) DEFAULT NULL,
  `payload` text DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_request_logs_request` (`request_id`),
  KEY `idx_request_logs_created` (`created_at`),
  KEY `idx_request_logs_user_created` (`user_public_id`,`created_at`),
  KEY `idx_request_logs_method_created` (`method`,`created_at`),
  KEY `idx_request_logs_result_created` (`result_code`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `role_permissions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `role_id` int(11) DEFAULT NULL,
  `permission_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_role_permissions_role_perm` (`role_id`,`permission_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `roles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `code` varchar(64) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `is_system` int(11) DEFAULT 0,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `saved_view_user_preferences` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `saved_view_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `is_pinned` tinyint(1) NOT NULL DEFAULT 0,
  `sort_order` int(11) NOT NULL DEFAULT 65535,
  `last_used_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_saved_view_user_preferences_public_id` (`public_id`),
  UNIQUE KEY `uq_saved_view_user_preferences_view_user` (`saved_view_id`,`user_id`),
  KEY `idx_saved_view_user_preferences_user_pinned` (`user_id`,`is_pinned`,`sort_order`),
  KEY `idx_saved_view_user_preferences_last_used` (`user_id`,`last_used_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `saved_views` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `updated_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `entity_type` varchar(64) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `filters` text DEFAULT NULL,
  `access_level` varchar(32) NOT NULL DEFAULT 'private',
  `display_filters` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`display_filters`)),
  `display_properties` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`display_properties`)),
  `rich_filters` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`rich_filters`)),
  `layout` varchar(32) NOT NULL DEFAULT 'list',
  `group_by` varchar(64) DEFAULT NULL,
  `order_by` varchar(64) DEFAULT NULL,
  `order_dir` varchar(8) DEFAULT NULL,
  `is_locked` tinyint(1) NOT NULL DEFAULT 0,
  `is_system` tinyint(1) NOT NULL DEFAULT 0,
  `sort_order` int(11) NOT NULL DEFAULT 65535,
  `archived_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  `row_version` int(10) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_saved_views_entity_access` (`entity_type`,`access_level`),
  KEY `idx_saved_views_user_entity` (`user_id`,`entity_type`),
  KEY `idx_saved_views_archived` (`archived_at`),
  KEY `idx_saved_views_sort_order` (`sort_order`),
  KEY `idx_saved_views_system_locked` (`is_system`,`is_locked`),
  KEY `idx_saved_views_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `security_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `actor_public_id` varchar(64) DEFAULT NULL,
  `event_type` varchar(64) DEFAULT NULL,
  `ip` varchar(128) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `details` text DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_security_logs_created` (`created_at`),
  KEY `idx_security_logs_actor_created` (`actor_public_id`,`created_at`),
  KEY `idx_security_logs_event_created` (`event_type`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `settings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `scope` varchar(64) DEFAULT NULL,
  `name` varchar(190) DEFAULT NULL,
  `value` text DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_settings_scope_name` (`scope`,`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `sla_policies` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `response_minutes` int(11) DEFAULT NULL,
  `resolve_minutes` int(11) DEFAULT NULL,
  `escalation_payload` text DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_sla_policies_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `statuses` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `scope` varchar(64) DEFAULT NULL,
  `code` varchar(64) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `color` varchar(32) DEFAULT NULL,
  `sort_order` int(11) DEFAULT NULL,
  `is_active` int(11) DEFAULT 1,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `wip_limit` int(11) NOT NULL DEFAULT 0,
  `is_closed` int(11) NOT NULL DEFAULT 0,
  `organization_id` int(11) DEFAULT NULL,
  `project_id` bigint(20) unsigned DEFAULT NULL,
  `progress_percent` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_statuses_organization` (`organization_id`),
  KEY `idx_statuses_project` (`project_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `project_statuses` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `organization_id` int(11) DEFAULT NULL,
  `project_id` bigint(20) unsigned NOT NULL,
  `status_code` varchar(64) NOT NULL,
  `title_override` varchar(255) DEFAULT NULL,
  `color_override` varchar(32) DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 100,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  UNIQUE KEY `uq_project_status_code` (`project_id`, `status_code`),
  KEY `idx_project_statuses_org_project` (`organization_id`, `project_id`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `sticky_notes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `owner_user_id` bigint(20) unsigned NOT NULL,
  `context_type` varchar(64) NOT NULL DEFAULT 'personal',
  `context_public_id` varchar(64) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `body` text NOT NULL,
  `color` varchar(32) NOT NULL DEFAULT 'yellow',
  `background_color` varchar(32) DEFAULT NULL,
  `visibility` varchar(32) NOT NULL DEFAULT 'private',
  `is_pinned` tinyint(1) NOT NULL DEFAULT 0,
  `sort_order` int(11) NOT NULL DEFAULT 65535,
  `converted_to_entity_type` varchar(64) DEFAULT NULL,
  `converted_to_entity_public_id` varchar(64) DEFAULT NULL,
  `converted_at` datetime DEFAULT NULL,
  `converted_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `meta_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`meta_json`)),
  `row_version` int(11) NOT NULL DEFAULT 1,
  `archived_at` datetime DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sticky_notes_public_id` (`public_id`),
  KEY `idx_sticky_notes_owner_context` (`owner_user_id`,`context_type`,`context_public_id`),
  KEY `idx_sticky_notes_context` (`context_type`,`context_public_id`),
  KEY `idx_sticky_notes_owner_pinned` (`owner_user_id`,`is_pinned`,`sort_order`),
  KEY `idx_sticky_notes_visibility` (`visibility`),
  KEY `idx_sticky_notes_archived_at` (`archived_at`),
  KEY `idx_sticky_notes_deleted_at` (`deleted_at`),
  KEY `idx_sticky_notes_converted` (`converted_to_entity_type`,`converted_to_entity_public_id`),
  KEY `idx_sticky_notes_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `subscriptions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `entity_type` varchar(64) DEFAULT NULL,
  `entity_public_id` varchar(64) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_subscriptions_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `subtasks` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `task_id` int(11) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `status_code` varchar(64) DEFAULT NULL,
  `assignee_user_id` int(11) DEFAULT NULL,
  `sort_order` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_subtasks_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `sync_state` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `scope` varchar(64) DEFAULT NULL,
  `cursor_value` varchar(255) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `tags` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `code` varchar(64) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `color` varchar(32) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `description` text DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_tags_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `task_activity_events` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `task_id` bigint(20) unsigned NOT NULL,
  `task_public_id` varchar(64) NOT NULL,
  `actor_user_id` bigint(20) unsigned DEFAULT NULL,
  `actor_type` varchar(32) NOT NULL DEFAULT 'user',
  `actor_public_id` varchar(64) DEFAULT NULL,
  `actor_display_name` varchar(255) DEFAULT NULL,
  `event_type` varchar(96) NOT NULL,
  `field_name` varchar(128) DEFAULT NULL,
  `old_value` text DEFAULT NULL,
  `new_value` text DEFAULT NULL,
  `old_label` varchar(255) DEFAULT NULL,
  `new_label` varchar(255) DEFAULT NULL,
  `related_entity_type` varchar(64) DEFAULT NULL,
  `related_entity_id` bigint(20) unsigned DEFAULT NULL,
  `related_entity_public_id` varchar(64) DEFAULT NULL,
  `related_entity_label` varchar(255) DEFAULT NULL,
  `message_key` varchar(128) DEFAULT NULL,
  `message_text` varchar(1000) DEFAULT NULL,
  `payload_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`payload_json`)),
  `visibility` varchar(32) NOT NULL DEFAULT 'default',
  `request_id` varchar(128) DEFAULT NULL,
  `source_type` varchar(64) DEFAULT NULL,
  `source_ref` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_task_activity_events_public_id` (`public_id`),
  KEY `idx_task_activity_events_task_created` (`task_id`,`created_at`),
  KEY `idx_task_activity_events_task_public_created` (`task_public_id`,`created_at`),
  KEY `idx_task_activity_events_actor_created` (`actor_user_id`,`created_at`),
  KEY `idx_task_activity_events_event_type` (`event_type`,`created_at`),
  KEY `idx_task_activity_events_related` (`related_entity_type`,`related_entity_public_id`),
  KEY `idx_task_activity_events_request_id` (`request_id`),
  KEY `idx_task_activity_events_deleted_at` (`deleted_at`),
  KEY `idx_task_activity_events_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `task_assignees` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `task_id` int(11) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_task_assignees_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `task_dependencies` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `task_id` int(11) DEFAULT NULL,
  `depends_on_task_id` int(11) DEFAULT NULL,
  `dependency_type` varchar(32) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_dep_task` (`task_id`),
  KEY `idx_dep_depends_on_task` (`depends_on_task_id`),
  KEY `idx_task_dependencies_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `task_estimates` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `task_id` bigint(20) unsigned NOT NULL,
  `task_public_id` varchar(64) NOT NULL,
  `estimate_set_id` bigint(20) unsigned NOT NULL,
  `estimate_option_id` bigint(20) unsigned DEFAULT NULL,
  `numeric_value` decimal(12,2) DEFAULT NULL,
  `text_value` varchar(255) DEFAULT NULL,
  `currency_code` varchar(8) DEFAULT NULL,
  `note` varchar(1000) DEFAULT NULL,
  `assigned_by_user_id` bigint(20) unsigned NOT NULL,
  `assigned_at` datetime NOT NULL,
  `updated_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `row_version` int(11) NOT NULL DEFAULT 1,
  `active_key` varchar(191) DEFAULT NULL,
  `archived_at` datetime DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_task_estimates_public_id` (`public_id`),
  UNIQUE KEY `uq_task_estimates_active_key` (`active_key`),
  KEY `idx_task_estimates_task_active` (`task_id`,`deleted_at`),
  KEY `idx_task_estimates_task_public` (`task_public_id`,`deleted_at`),
  KEY `idx_task_estimates_set_value` (`estimate_set_id`,`numeric_value`),
  KEY `idx_task_estimates_option` (`estimate_option_id`),
  KEY `idx_task_estimates_assigned_by` (`assigned_by_user_id`,`assigned_at`),
  KEY `idx_task_estimates_deleted_at` (`deleted_at`),
  KEY `idx_task_estimates_updated_at` (`updated_at`),
  KEY `idx_task_estimates_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `task_key_counters` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `scope_key` varchar(64) NOT NULL,
  `scope_type` varchar(32) NOT NULL,
  `project_id` bigint(20) unsigned DEFAULT NULL,
  `prefix` varchar(10) NOT NULL,
  `current_value` bigint(20) unsigned NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_task_key_counters_scope_key` (`scope_key`),
  KEY `idx_task_key_counters_project_id` (`project_id`),
  KEY `idx_task_key_counters_prefix` (`prefix`),
  KEY `idx_task_key_counters_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `task_relations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `parent_task_id` int(11) DEFAULT NULL,
  `child_task_id` int(11) DEFAULT NULL,
  `relation_type` varchar(32) DEFAULT NULL,
  `sort_order` int(11) DEFAULT 0,
  `legacy_subtask_public_id` varchar(64) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  UNIQUE KEY `idx_task_rel_child_type` (`child_task_id`,`relation_type`),
  UNIQUE KEY `idx_task_rel_legacy` (`legacy_subtask_public_id`),
  KEY `idx_task_rel_parent_type_sort` (`parent_task_id`,`relation_type`,`sort_order`),
  KEY `idx_task_relations_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `task_relations_v2` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `source_task_id` bigint(20) unsigned NOT NULL,
  `target_task_id` bigint(20) unsigned NOT NULL,
  `relation_type` varchar(32) NOT NULL,
  `active_key` varchar(191) DEFAULT NULL,
  `note` text DEFAULT NULL,
  `created_by_user_id` bigint(20) unsigned NOT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `row_version` int(11) NOT NULL DEFAULT 1,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_task_relations_v2_public_id` (`public_id`),
  UNIQUE KEY `uq_task_relations_v2_active_key` (`active_key`),
  KEY `idx_task_relations_v2_source` (`source_task_id`,`deleted_at`),
  KEY `idx_task_relations_v2_target` (`target_task_id`,`deleted_at`),
  KEY `idx_task_relations_v2_type` (`relation_type`,`deleted_at`),
  KEY `idx_task_relations_v2_created_by` (`created_by_user_id`,`created_at`),
  KEY `idx_task_relations_v2_deleted_at` (`deleted_at`),
  KEY `idx_task_relations_v2_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `task_status_history` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `task_id` int(11) DEFAULT NULL,
  `old_status` varchar(64) DEFAULT NULL,
  `new_status` varchar(64) DEFAULT NULL,
  `changed_by_user_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_task_status_history_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `task_templates` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `payload` text DEFAULT NULL,
  `is_active` int(11) DEFAULT 1,
  `created_by_user_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_task_templates_created_by` (`created_by_user_id`),
  KEY `idx_task_templates_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `task_watchers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `task_id` int(11) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_task_watchers_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `tasks` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `project_id` int(11) DEFAULT NULL,
  `parent_task_id` int(11) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `status_code` varchar(64) DEFAULT NULL,
  `sla_policy_id` int(11) DEFAULT NULL,
  `sla_response_deadline` datetime DEFAULT NULL,
  `sla_resolve_deadline` datetime DEFAULT NULL,
  `sla_breached` tinyint(4) NOT NULL DEFAULT 0,
  `priority_code` varchar(64) DEFAULT NULL,
  `task_key` varchar(32) DEFAULT NULL,
  `task_key_prefix` varchar(10) DEFAULT NULL,
  `task_sequence_number` bigint(20) unsigned DEFAULT NULL,
  `due_at` datetime DEFAULT NULL,
  `start_at` datetime DEFAULT NULL,
  `end_at` datetime DEFAULT NULL,
  `assignee_user_id` int(11) DEFAULT NULL,
  `creator_user_id` int(11) DEFAULT NULL,
  `archived_at` datetime DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `source_type` varchar(64) DEFAULT NULL,
  `source_id` varchar(255) DEFAULT NULL,
  `source_url` varchar(2048) DEFAULT NULL,
  `source_payload_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`source_payload_json`)),
  `row_version` int(11) NOT NULL DEFAULT 1,
  `client_public_id` varchar(64) DEFAULT NULL,
  `activity_code` varchar(64) DEFAULT NULL,
  `override_cost_rate` decimal(12,2) DEFAULT NULL,
  `override_bill_rate` decimal(12,2) DEFAULT NULL,
  `override_payout_rate` decimal(12,2) DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  `reassignment_count` int(10) unsigned NOT NULL DEFAULT 0,
  `state_snapshot_json` mediumtext DEFAULT NULL,
  `state_snapshot_checkpoint_id` bigint(20) unsigned DEFAULT NULL,
  `state_snapshot_updated_at` datetime DEFAULT NULL,
  `state_snapshot_updated_by` bigint(20) unsigned DEFAULT NULL,
  `agent_bounce_count` smallint(5) unsigned NOT NULL DEFAULT 0,
  `agent_reassignment_count` smallint(5) unsigned NOT NULL DEFAULT 0,
  `agent_consecutive_failures` smallint(5) unsigned NOT NULL DEFAULT 0,
  `agent_last_failure_hash` char(64) DEFAULT NULL,
  `needs_human_triage` tinyint(1) NOT NULL DEFAULT 0,
  `triage_reason` varchar(255) DEFAULT NULL,
  `origin_trust` varchar(16) NOT NULL DEFAULT 'trusted',
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  UNIQUE KEY `uq_tasks_task_key` (`task_key`),
  KEY `idx_tasks_project` (`project_id`),
  KEY `idx_tasks_status` (`status_code`),
  KEY `idx_tasks_due` (`due_at`),
  KEY `idx_tasks_start_at` (`start_at`),
  KEY `idx_tasks_updated_public` (`updated_at`,`public_id`),
  KEY `idx_tasks_active_updated` (`deleted_at`,`archived_at`,`updated_at`,`public_id`),
  KEY `idx_tasks_project_active_updated` (`project_id`,`deleted_at`,`archived_at`,`updated_at`),
  KEY `idx_tasks_status_active_updated` (`status_code`,`deleted_at`,`archived_at`,`updated_at`),
  KEY `idx_tasks_priority_active_updated` (`priority_code`,`deleted_at`,`archived_at`,`updated_at`),
  KEY `idx_tasks_assignee_active_updated` (`assignee_user_id`,`deleted_at`,`archived_at`,`updated_at`),
  KEY `idx_tasks_creator_active_updated` (`creator_user_id`,`deleted_at`,`archived_at`,`updated_at`),
  KEY `idx_tasks_task_key_prefix_sequence` (`task_key_prefix`,`task_sequence_number`),
  KEY `idx_tasks_task_sequence_number` (`task_sequence_number`),
  KEY `idx_tasks_client_public_id` (`client_public_id`),
  KEY `idx_tasks_source` (`source_type`,`source_id`),
  KEY `idx_tasks_activity_code` (`activity_code`),
  KEY `idx_tasks_organization` (`organization_id`),
  KEY `idx_tasks_org_triage_deleted` (`organization_id`,`needs_human_triage`,`deleted_at`),
  FULLTEXT KEY `ft_tasks_search` (`title`,`description`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `teams` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `team_type` varchar(32) NOT NULL DEFAULT 'team',
  `parent_id` int(11) DEFAULT NULL,
  `code` varchar(64) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `manager_user_id` int(11) DEFAULT NULL,
  `created_by_user_id` int(11) DEFAULT NULL,
  `member_user_ids` text DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  `row_version` int(10) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_teams_created_by` (`created_by_user_id`),
  KEY `idx_teams_type` (`team_type`),
  KEY `idx_teams_parent` (`parent_id`),
  KEY `idx_teams_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `two_factor_secrets` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `secret_hash` varchar(255) DEFAULT NULL,
  `backup_codes` text DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `last_totp_step` bigint(20) DEFAULT 0,
  `last_login_nonce_hash` varchar(128) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `user_roles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `role_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_user_roles_user_role` (`user_id`,`role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `user_sessions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `token_hash` varchar(255) DEFAULT NULL,
  `ip` varchar(128) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `device_fingerprint` varchar(64) DEFAULT NULL,
  `device_name` varchar(190) DEFAULT NULL,
  `expires_at` datetime DEFAULT NULL,
  `revoked_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_sessions_token` (`token_hash`),
  KEY `idx_sessions_user_device` (`user_id`,`device_fingerprint`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `login` varchar(120) DEFAULT NULL,
  `email` varchar(190) DEFAULT NULL,
  `password_hash` varchar(255) DEFAULT NULL,
  `auth_token_hash` varchar(255) DEFAULT NULL,
  `full_name` varchar(255) DEFAULT NULL,
  `locale` varchar(16) DEFAULT NULL,
  `is_active` int(11) DEFAULT 1,
  `is_root` int(11) DEFAULT 0,
  `created_by_user_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `cost_rate` decimal(12,2) DEFAULT NULL,
  `bill_rate` decimal(12,2) DEFAULT NULL,
  `is_external` tinyint(1) NOT NULL DEFAULT 0,
  `external_invitation_expires_at` datetime DEFAULT NULL,
  `external_role` varchar(20) NOT NULL DEFAULT 'observer',
  `payout_rate` decimal(12,2) DEFAULT NULL,
  `avatar_path` varchar(512) DEFAULT NULL,
  `avatar_mime` varchar(64) DEFAULT NULL,
  `avatar_updated_at` datetime DEFAULT NULL,
  `row_version` int(10) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  UNIQUE KEY `login` (`login`),
  KEY `idx_users_login` (`login`),
  KEY `idx_users_created_by` (`created_by_user_id`),
  KEY `idx_users_is_external` (`is_external`),
  KEY `idx_users_external_invitation_expiry` (`is_external`,`external_invitation_expires_at`),
  KEY `idx_users_external_role` (`external_role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `webhook_deliveries` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `webhook_id` int(11) DEFAULT NULL,
  `event_code` varchar(64) DEFAULT NULL,
  `status` varchar(32) DEFAULT NULL,
  `response_code` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `payload_json` text DEFAULT NULL,
  `signature` varchar(255) DEFAULT NULL,
  `attempts` int(11) NOT NULL DEFAULT 0,
  `next_run_at` datetime DEFAULT NULL,
  `locked_at` datetime DEFAULT NULL,
  `last_error` text DEFAULT NULL,
  `dead_letter` int(11) NOT NULL DEFAULT 0,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  `source_event_id` varchar(64) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  UNIQUE KEY `uq_webhook_source_event` (`webhook_id`,`source_event_id`),
  KEY `idx_webhook_deliveries_queue_runnable` (`status`,`dead_letter`,`next_run_at`,`locked_at`,`created_at`),
  KEY `idx_webhook_deliveries_attempts` (`attempts`,`updated_at`),
  KEY `idx_webhook_deliveries_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `webhook_subscriptions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `endpoint` text DEFAULT NULL,
  `secret_hash` varchar(255) DEFAULT NULL,
  `events` text DEFAULT NULL,
  `is_active` int(11) DEFAULT 1,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  `row_version` int(10) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_webhook_subscriptions_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `work_cycles` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `project_id` bigint(20) unsigned NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `goal` text DEFAULT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'planned',
  `start_at` datetime DEFAULT NULL,
  `end_at` datetime DEFAULT NULL,
  `timezone` varchar(64) DEFAULT NULL,
  `owner_user_id` bigint(20) unsigned DEFAULT NULL,
  `created_by_user_id` bigint(20) unsigned NOT NULL,
  `completed_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `archived_at` datetime DEFAULT NULL,
  `progress_snapshot_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`progress_snapshot_json`)),
  `meta_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`meta_json`)),
  `sort_order` int(11) NOT NULL DEFAULT 65535,
  `row_version` int(11) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_work_cycles_public_id` (`public_id`),
  KEY `idx_work_cycles_project_status` (`project_id`,`status`),
  KEY `idx_work_cycles_project_dates` (`project_id`,`start_at`,`end_at`),
  KEY `idx_work_cycles_owner_status` (`owner_user_id`,`status`),
  KEY `idx_work_cycles_created_by` (`created_by_user_id`,`created_at`),
  KEY `idx_work_cycles_completed_at` (`completed_at`),
  KEY `idx_work_cycles_archived_at` (`archived_at`),
  KEY `idx_work_cycles_deleted_at` (`deleted_at`),
  KEY `idx_work_cycles_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `work_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `task_id` int(11) DEFAULT NULL,
  `minutes_spent` int(11) DEFAULT NULL,
  `note` text DEFAULT NULL,
  `logged_at` datetime DEFAULT NULL,
  `started_at` datetime DEFAULT NULL,
  `ended_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `activity_code` varchar(64) DEFAULT NULL,
  `cost_rate_snapshot` decimal(12,2) DEFAULT NULL,
  `bill_rate_snapshot` decimal(12,2) DEFAULT NULL,
  `payout_rate_snapshot` decimal(12,2) DEFAULT NULL,
  `currency_code` varchar(8) DEFAULT NULL,
  `cost_source_type` varchar(32) DEFAULT NULL,
  `cost_source_ref` varchar(64) DEFAULT NULL,
  `bill_source_type` varchar(32) DEFAULT NULL,
  `bill_source_ref` varchar(64) DEFAULT NULL,
  `payout_source_type` varchar(32) DEFAULT NULL,
  `payout_source_ref` varchar(64) DEFAULT NULL,
  `rate_resolved_at` datetime DEFAULT NULL,
  `rate_ambiguous` tinyint(1) NOT NULL DEFAULT 0,
  `rate_locked_at` datetime DEFAULT NULL,
  `client_public_id` varchar(64) DEFAULT NULL,
  `project_public_id` varchar(64) DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  `row_version` int(10) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_work_logs_interval` (`user_id`,`started_at`,`ended_at`),
  KEY `idx_work_logs_client` (`client_public_id`,`logged_at`),
  KEY `idx_work_logs_project` (`project_public_id`,`logged_at`),
  KEY `idx_work_logs_activity` (`activity_code`),
  KEY `idx_work_logs_payout` (`user_id`,`payout_rate_snapshot`),
  KEY `idx_work_logs_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `working_hours` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) DEFAULT NULL,
  `calendar_id` int(11) DEFAULT NULL,
  `weekday` int(11) DEFAULT NULL,
  `start_time` varchar(8) DEFAULT NULL,
  `end_time` varchar(8) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  KEY `idx_working_hours_organization` (`organization_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `yandex_calendar_connections` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `user_id` int(11) NOT NULL,
  `account_email` varchar(190) NOT NULL,
  `caldav_username` varchar(190) NOT NULL,
  `credential_encrypted` text NOT NULL,
  `auth_mode` varchar(32) NOT NULL DEFAULT 'app_password',
  `status` varchar(32) NOT NULL DEFAULT 'active',
  `last_error` text DEFAULT NULL,
  `last_sync_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  UNIQUE KEY `uq_yandex_calendar_connection_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `yandex_calendar_events` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `source_id` int(11) NOT NULL,
  `external_uid` varchar(512) NOT NULL,
  `recurrence_id` varchar(128) DEFAULT NULL,
  `event_href` varchar(1024) DEFAULT NULL,
  `etag` varchar(255) DEFAULT NULL,
  `recurrence_rule` text DEFAULT NULL,
  `event_start` datetime DEFAULT NULL,
  `event_end` datetime DEFAULT NULL,
  `is_all_day` int(11) NOT NULL DEFAULT 0,
  `all_day_start` date DEFAULT NULL,
  `all_day_end` date DEFAULT NULL,
  `crm_event_public_id` varchar(64) DEFAULT NULL,
  `last_synced_at` datetime DEFAULT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'active',
  `last_error` text DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  UNIQUE KEY `uq_yandex_calendar_event` (`source_id`,`external_uid`,`recurrence_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `yandex_calendar_sources` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `connection_id` int(11) NOT NULL,
  `calendar_href` varchar(512) NOT NULL,
  `display_name` varchar(255) DEFAULT NULL,
  `timezone` varchar(128) DEFAULT NULL,
  `direction` varchar(32) NOT NULL DEFAULT 'yandex_to_crm',
  `is_enabled` int(11) NOT NULL DEFAULT 1,
  `is_primary` int(11) NOT NULL DEFAULT 0,
  `ctag` varchar(255) DEFAULT NULL,
  `last_sync_at` datetime DEFAULT NULL,
  `last_error` text DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_id` (`public_id`),
  UNIQUE KEY `uq_yandex_calendar_source` (`connection_id`,`calendar_href`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;



-- Agent swarm coordination snapshot schema (same shape as AgentSwarmCoordinationMigration)
CREATE TABLE IF NOT EXISTS `agent_playbooks` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `name` varchar(64) NOT NULL,
  `title` varchar(160) NOT NULL,
  `description` varchar(500) NOT NULL,
  `body_markdown` mediumtext NOT NULL,
  `is_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `row_version` int(10) unsigned NOT NULL DEFAULT 1,
  `created_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `updated_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_agent_playbooks_public_id` (`public_id`),
  UNIQUE KEY `uq_agent_playbooks_org_name` (`organization_id`,`name`),
  KEY `idx_agent_playbooks_org_enabled` (`organization_id`,`is_enabled`,`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `agent_playbook_versions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `playbook_id` bigint unsigned NOT NULL,
  `organization_id` bigint unsigned NOT NULL DEFAULT 0,
  `version` int unsigned NOT NULL,
  `name` varchar(64) NOT NULL,
  `title` varchar(160) NOT NULL,
  `description` varchar(500) NOT NULL,
  `body_markdown` mediumtext NOT NULL,
  `is_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `change_note` varchar(500) DEFAULT NULL,
  `created_by_user_id` bigint unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_agent_playbook_versions_public_id` (`public_id`),
  UNIQUE KEY `uq_agent_playbook_versions_version` (`playbook_id`,`version`),
  KEY `idx_agent_playbook_versions_org` (`organization_id`,`playbook_id`,`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;

CREATE TABLE IF NOT EXISTS `agent_runs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `organization_id` bigint unsigned NOT NULL DEFAULT 0,
  `organization_public_id` varchar(64) DEFAULT NULL,
  `actor_user_id` bigint unsigned NOT NULL DEFAULT 0,
  `actor_public_id` varchar(64) NOT NULL DEFAULT '',
  `title` varchar(255) NOT NULL,
  `status` varchar(24) NOT NULL DEFAULT 'pending',
  `current_step` int unsigned NOT NULL DEFAULT 0,
  `total_steps` int unsigned NOT NULL DEFAULT 0,
  `cancel_requested` tinyint(1) NOT NULL DEFAULT 0,
  `attempts` int unsigned NOT NULL DEFAULT 0,
  `claim_token` varchar(64) DEFAULT NULL,
  `lease_expires_at` datetime DEFAULT NULL,
  `approval_reviewers_json` mediumtext DEFAULT NULL,
  `credential_payload` mediumtext DEFAULT NULL,
  `status_message` varchar(255) DEFAULT NULL,
  `last_error_code` varchar(64) DEFAULT NULL,
  `last_error` varchar(255) DEFAULT NULL,
  `row_version` int unsigned NOT NULL DEFAULT 1,
  `started_at` datetime DEFAULT NULL,
  `finished_at` datetime DEFAULT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_agent_runs_public_id` (`public_id`),
  KEY `idx_agent_runs_owner_status` (`organization_id`,`actor_user_id`,`status`,`created_at`),
  KEY `idx_agent_runs_status_lease` (`status`,`lease_expires_at`),
  KEY `idx_agent_runs_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `agent_run_steps` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `run_id` bigint unsigned NOT NULL,
  `run_public_id` varchar(64) NOT NULL,
  `organization_id` bigint unsigned NOT NULL DEFAULT 0,
  `step_index` int unsigned NOT NULL,
  `title` varchar(255) DEFAULT NULL,
  `tool` varchar(128) NOT NULL,
  `action` varchar(64) DEFAULT NULL,
  `arguments_payload` mediumtext NOT NULL,
  `result_payload` mediumtext DEFAULT NULL,
  `error_code` varchar(64) DEFAULT NULL,
  `error_message` varchar(255) DEFAULT NULL,
  `status` varchar(24) NOT NULL DEFAULT 'pending',
  `attempts` int unsigned NOT NULL DEFAULT 0,
  `max_attempts` int unsigned NOT NULL DEFAULT 3,
  `retry_delay_seconds` int unsigned NOT NULL DEFAULT 30,
  `requires_approval` tinyint(1) NOT NULL DEFAULT 0,
  `approval_public_id` varchar(64) DEFAULT NULL,
  `next_attempt_at` datetime DEFAULT NULL,
  `started_at` datetime DEFAULT NULL,
  `finished_at` datetime DEFAULT NULL,
  `row_version` int unsigned NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_agent_run_steps_public_id` (`public_id`),
  UNIQUE KEY `uq_agent_run_steps_index` (`run_id`,`step_index`),
  KEY `idx_agent_run_steps_run_status` (`run_id`,`status`,`step_index`),
  KEY `idx_agent_run_steps_approval` (`approval_public_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `project_lessons` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(64) NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `project_public_id` varchar(64) NOT NULL,
  `title` varchar(200) NOT NULL,
  `situation` text DEFAULT NULL,
  `lesson` text NOT NULL,
  `tags_json` mediumtext DEFAULT NULL,
  `transfer_key` varchar(160) NOT NULL DEFAULT '',
  `source_experience_public_id` varchar(64) DEFAULT NULL,
  `status` varchar(16) NOT NULL DEFAULT 'pending',
  `proposed_by_user_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `reviewed_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `review_note` varchar(1000) DEFAULT NULL,
  `task_public_id` varchar(64) DEFAULT NULL,
  `superseded_by_public_id` varchar(64) DEFAULT NULL,
  `superseded_at` datetime DEFAULT NULL,
  `row_version` int(10) unsigned NOT NULL DEFAULT 1,
  `deleted_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_project_lessons_public_id` (`public_id`),
  KEY `idx_project_lessons_project_status` (`organization_id`,`project_public_id`,`status`,`updated_at`),
  KEY `idx_project_lessons_project_updated` (`organization_id`,`project_public_id`,`updated_at`),
  KEY `idx_project_lessons_author` (`organization_id`,`proposed_by_user_id`),
  KEY `idx_project_lessons_transfer` (`organization_id`,`project_public_id`,`transfer_key`),
  KEY `idx_project_lessons_task` (`organization_id`,`project_public_id`,`task_public_id`),
  FULLTEXT KEY `ft_project_lessons_search` (`title`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `agent_swarm_runs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `organization_id` bigint(20) unsigned NOT NULL,
  `swarm_run_id` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `parent_task_public_id` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `project_public_id` varchar(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `repo_scope` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
  `base_sha` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_by_user_id` bigint(20) unsigned NOT NULL,
  `parent_agent_id` varchar(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `parent_lease_run_id` varchar(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `parent_generation` bigint(20) unsigned NOT NULL,
  `payload_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `trace_id` char(32) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `status` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_at` datetime NOT NULL,
  `finished_at` datetime DEFAULT NULL,
  `summary` text DEFAULT NULL,
  `tokens_in` bigint(20) unsigned NOT NULL DEFAULT 0,
  `tokens_out` bigint(20) unsigned NOT NULL DEFAULT 0,
  `cost_usd` decimal(12,6) NOT NULL DEFAULT 0.000000,
  `budget_limit_usd` decimal(12,6) DEFAULT NULL,
  `max_events_without_progress` int(10) unsigned NOT NULL DEFAULT 20,
  `state_snapshot_json` mediumtext DEFAULT NULL,
  `state_snapshot_checkpoint_event_id` bigint(20) unsigned DEFAULT NULL,
  `state_snapshot_updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_agent_swarm_run` (`organization_id`,`swarm_run_id`),
  KEY `idx_agent_swarm_parent` (`organization_id`,`parent_task_public_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `agent_swarm_participants` (
  `organization_id` bigint(20) unsigned NOT NULL,
  `swarm_run_id` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `task_public_id` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `agent_id` varchar(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `participant_user_id` bigint(20) unsigned DEFAULT NULL,
  `registered_by_user_id` bigint(20) unsigned NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`organization_id`,`swarm_run_id`,`task_public_id`),
  UNIQUE KEY `uq_agent_swarm_participant_agent` (`organization_id`,`swarm_run_id`,`agent_id`),
  KEY `idx_agent_swarm_participant_task` (`organization_id`,`task_public_id`),
  KEY `idx_agent_swarm_participant_user` (`organization_id`,`participant_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Repo-scoped mutex row; it serializes only the short path-overlap transaction.
CREATE TABLE IF NOT EXISTS `agent_source_claim_scopes` (
  `organization_id` bigint(20) unsigned NOT NULL,
  `repo_scope` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`organization_id`,`repo_scope`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `agent_source_path_claims` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `organization_id` bigint(20) unsigned NOT NULL,
  `repo_scope` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
  `path_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `normalized_path` varchar(512) NOT NULL,
  `swarm_run_id` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `base_sha` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `task_public_id` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `agent_id` varchar(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `lease_run_id` varchar(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `lease_generation` bigint(20) unsigned NOT NULL,
  `owner_user_id` bigint(20) unsigned NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_agent_source_path` (`organization_id`,`repo_scope`,`path_hash`),
  KEY `idx_agent_source_claim_run` (`organization_id`,`swarm_run_id`,`task_public_id`),
  KEY `idx_agent_source_claim_lease` (`organization_id`,`task_public_id`,`lease_generation`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `agent_swarm_events` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `organization_id` bigint(20) unsigned NOT NULL,
  `swarm_run_id` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `event_id` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `operation_id` varchar(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `event_kind` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `stage` varchar(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `owner_user_id` bigint(20) unsigned NOT NULL,
  `agent_id` varchar(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `task_public_id` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `lease_run_id` varchar(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `lease_generation` bigint(20) unsigned NOT NULL,
  `body` text NOT NULL,
  `payload_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `trace_id` char(32) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_agent_swarm_event` (`organization_id`,`swarm_run_id`,`event_id`),
  KEY `idx_agent_swarm_event_cursor` (`organization_id`,`swarm_run_id`,`id`),
  KEY `idx_agent_swarm_event_task` (`organization_id`,`swarm_run_id`,`task_public_id`,`id`),
  KEY `idx_agent_swarm_event_kind_created` (`event_kind`,`created_at`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Baseline migrations state
INSERT IGNORE INTO `migrations` (`migration_key`, `description`, `applied_at`) VALUES
('20261007_000002_agent_journal', 'Idempotent task journal events linked to native comments', NOW()),
('20261009_000001_agent_swarm_coordination', 'Run-scoped agent coordination, source path claims and events', NOW()),
('20261007_000001_agent_leases', 'Central agent leases with fencing generations', NOW()),
('20261005_000005_ai_chat_retention_index', 'Index AI chat run retention and lease cleanup', NOW()),
('20261005_000004_ai_chat_budgets', 'Atomic per-user AI chat request and token reservations', NOW()),
('20261004_000001_ai_agent_name_cleanup', 'Replace legacy AI Copilot titles and user names with AI Assistant', NOW()),
('20261004_000001_ai_chat_runs', 'Persist resumable AI chat execution and checkpoints', NOW()),
('20260417_000001_initial_schema', 'Initial CRM schema and dictionaries', NOW()),
('20260418_000002_comment_drafts', 'Add comment drafts table for task-level draft save/restore', NOW()),
('20260418_000003_organization_memberships', 'Add organization memberships for workspace isolation baseline', NOW()),
('20260418_000004_company_client_contact_ownership', 'Add created_by_user_id ownership columns for companies/clients/contacts and indexes', NOW()),
('20260418_000005_template_workflow_ownership', 'Add created_by_user_id ownership columns for templates and workflow rules', NOW()),
('20260419_000006_list_query_indexes', 'Hardening indexes for list/search/cursor endpoints (tasks/projects/logs/audit/activity)', NOW()),
('20260419_000007_index_repair', 'Repair and enforce baseline + list-query indexes for existing installations', NOW()),
('20260419_000008_session_device_model', 'Add device fingerprint/name fields on user sessions and device index', NOW()),
('20260420_000009_team_members', 'Add member_user_ids column to teams for team composition', NOW()),
('20260423_000010_project_teams', 'Add team_public_id column to projects for team ownership and access', NOW()),
('20260423_000015_team_creators', 'Add created_by_user_id to teams and backfill from manager where possible', NOW()),
('20260423_000020_notification_event_payload', 'Expand notifications with entity/action/actor/link metadata and indexes', NOW()),
('20260421_000010_task_subtask_relations', 'Store subtasks as full tasks linked by parent-child relations', NOW()),
('20260422_000010_client_profile_expansion', 'Expand clients schema with legal/person/bank/profile fields', NOW()),
('20260424_000001_calendar_event_description', 'Add description field to calendar events', NOW()),
('20260814_000001_calendar_event_source_privacy', 'Add source ownership metadata to calendar events for private integrations', NOW()),
('20260425_000001_ai_foundation', 'AI foundation tables, indexes and baseline defaults', NOW()),
('20260426_000033_ai_jobs_runtime_compatibility', 'Ensure ai_jobs compatibility columns for cron/runtime reads', NOW()),
('20260427_000034_ai_index_coverage', 'Ensure AI index coverage for public_id/intent/entity/actor/status/created_at access patterns', NOW()),
('20260427_000035_ai_author_timestamp_coverage', 'Ensure AI mutable tables have author fields where applicable', NOW()),
('20260427_000036_ai_suggestions_input_hash', 'Add ai_suggestions.input_hash for background deduplication', NOW()),
('20260430_000037_ai_suggestions_cache_freshness', 'Add ai_suggestions cache/freshness columns and indexes', NOW()),
('20260505_000040_import_export_jobs_queue_runtime', 'Add queue runtime columns for import/export jobs', NOW()),
('20260505_000041_notification_push_queue_runtime', 'Create queue table for async push dispatch runtime', NOW()),
('20260506_000042_webhook_deliveries_queue_runtime', 'Add queue runtime columns for async webhook deliveries', NOW()),
('20260518_000001_crm_entity_consolidation', 'Consolidate clients+companies into counterparties, add contact roles, unify teams+departments with hierarchy', NOW()),
('20260618_000001_core_update_system', 'Create core update history/log tables and system.update permission', NOW()),
('20260615_000001_knowledge_spaces_hierarchy', 'Add parent_id to knowledge_spaces for nested subspaces hierarchy', NOW()),
('20260606_000001_recurring_processor', 'Add last_processed_at to recurring_rules and next_occurrence to recurring_instances', NOW()),
('20260607_000001_recurring_rule_title', 'Add human-readable titles to recurring rules', NOW()),
('20261214_000001_cron_log_directories', 'Ensure storage/logs and storage_api/logs exist for scheduled CLI jobs', NOW()),
('20261214_000002_task_own_only_permission', 'Seed task.own_only permission for scoped human roles', NOW()),
('20261214_000003_project_own_only_permission', 'Seed project.own_only permission for scoped human roles', NOW()),
('20261215_000001_knowledge_own_only_permission', 'Seed knowledge.own_only permission for scoped human roles', NOW()),
('20261214_000004_session_hygiene', 'Mark expired user_sessions rows as revoked', NOW()),
('20260611_000001_gantt_performance_indexes', 'Add missing indexes for Gantt page performance (milestones, dependencies, entity_tags)', NOW()),
('20261004_000002_task_start_at_range_index', 'Index task start dates for bounded calendar range queries', NOW()),
('20260613_000001_knowledge_base', 'Add Knowledge Base spaces, pages, drafts, versions, links, templates and permissions', NOW()),
('20260806_000001_knowledge_entity_link_uniqueness', 'Prevent duplicate knowledge entity links per page and entity', NOW()),
('20260614_000002_knowledge_comments_repair', 'Repair Knowledge Base comments table for existing installations', NOW()),
('20260616_000001_intake_items', 'Create intake items and intake item activities tables', NOW()),
('20260616_000002_task_human_readable_keys', 'Add human-readable task keys and project task prefixes', NOW()),
('20260616_000003_task_relations_v2', 'Create semantic task relations table', NOW()),
('20260616_000004_saved_views_v2', 'Extend saved views with layouts, access, display properties and user preferences', NOW()),
('20260616_000005_task_activity_feed', 'Create task activity feed events table', NOW()),
('20260616_000006_work_cycles', 'Create work cycles, cycle tasks and cycle snapshots', NOW()),
('20260616_000007_project_modules', 'Create project modules, module tasks, members and links', NOW()),
('20260616_000008_knowledge_page_versions', 'Add knowledge page versions and locking fields', NOW()),
('20260616_000008_sticky_notes', 'Create sticky_notes table', NOW()),
('20260616_000011_task_estimates', 'Create estimate sets, options and task estimates tables', NOW()),
('20260621_000001_knowledge_source_metadata', 'Add source metadata fields and page properties for external imports (Confluence migration)', NOW()),
('20260623_000001_rate_limits', 'Create rate_limits table for DB-based rate limiting', NOW()),
('20260804_000001_counterparty_address_actual', 'Add actual (physical) address field to counterparties', NOW()),
('20260804_000002_task_direct_client', 'Add direct task-to-client link (client_public_id on tasks)', NOW()),
('20260810_000001_tags_description', 'Add description column to tags for existing installs', NOW()),
('20260811_000001_task_chat_source', 'Add source metadata (chat dialogue reference) to tasks', NOW()),
('20260811_000002_worklog_interval', 'Add exact started_at/ended_at intervals to work_logs for overlap-aware time analytics', NOW()),
('20260819_000001_external_users', 'External users (client portal): is_external flag, contacts.user_id link, external_guest role', NOW()),
('20260820_000002_external_invitation_lifecycle', 'External users: invitation expiry metadata and lookup index', NOW()),
('20260821_000001_external_user_roles', 'External users: observer/executor role + per-project access grants for executors', NOW()),
('20260821_000003_external_portal_integration', 'Add knowledge_pages.client_visible flag for portal visibility; no schema change needed for chats.type.', NOW()),
('20260821_000004_projects_deleted_at', 'Add deleted_at column to projects for soft-delete support', NOW()),
('20261213_000002_project_planned_dates', 'Add optional planned_start_date and planned_end_date to projects', NOW()),
('20261213_000001_module_event_journal', 'Create the transactional module event journal and quota ledger', NOW()),
('20261215_000001_module_role_versions', 'Create module role versions table and add route snapshot column to the module event journal', NOW()),
('20261215_000002_task_assignment_versions', 'Create task assignment versions table and backfill existing tasks', NOW()),
('20261215_000003_module_event_journal_microseconds', 'Store module event occurrence time with microsecond precision', NOW()),
('20260821_000002_rate_cards', 'Rate cards: price lists with per-user/role/activity lines and counterparty/project assignments', NOW()),
('20260821_000003_worklog_rate_columns', 'Financial rate columns on work_logs, tasks, and users.payout_rate', NOW()),
('20260821_000004_worklog_rate_indexes', 'Indexes for financial rate columns on work_logs and tasks', NOW()),
('20260821_000005_finance_permissions', 'Finance permissions: seed codes + grant view_own_payout to external_guest', NOW()),
('20260821_000006_activity_code_dictionary', 'Seed the worklog activity code dictionary (statuses scope worklog_activity)', NOW()),
('20260823_000001_file_visibility', 'File visibility: is_internal flag to hide internal attachments from external users', NOW()),
('20260823_000002_two_factor_hardening', '2FA hardening: TOTP step replay prevention and login token nonce tracking', NOW()),
('20260824_000001_knowledge_template_space', 'Knowledge templates: add space_id for space-scoped templates', NOW()),
('20260907_000001_api_keys_name', 'Add name column to api_keys for existing installs', NOW()),
('20260908_000001_api_key_preview', 'Add key_preview column to api_keys for identification in admin UI', NOW()),
('20260911_000001_agent_memory', 'Create agent_memory table for autonomous agent scratchpad and persistent state', NOW()),
('20260913_000001_knowledge_spaces_deleted_at', 'Add deleted_at to knowledge_spaces for the section recycle bin', NOW()),
('20260913_000002_task_status_closure', 'Add is_closed flag to statuses and backfill terminal task statuses', NOW()),
('20260915_000002_knowledge_page_version_counter_backfill', 'Backfill knowledge_pages.last_version_number from stored page versions', NOW()),
('20260916_000001_project_task_key_prefix_backfill', 'Assign a unique task-key prefix to every project that has none', NOW()),
('20260501_000038_ai_suggestions_organization_scope', 'Scope AI suggestions and analytics explanations by workspace', NOW()),
('20260918_000001_organization_scope', 'Add nullable organization scope and backfill legacy business data', NOW()),
('20260918_000002_organization_invitation_scope', 'Add organization scope, role and revocation metadata to invitations', NOW()),
('20260918_000003_organization_recycle_bin_scope', 'Add organization scope to recycle-bin records and backfill legacy files', NOW()),
('20260918_000003_organization_secondary_scope', 'Extend organization scope to dependent business stores', NOW()),
('20260919_000006_organization_rate_cards_scope', 'Scope rate cards, lines and assignments by workspace', NOW()),
('20260919_000004_organization_knowledge_scope', 'Scope knowledge spaces and pages by workspace', NOW()),
('20260919_000004_organization_ideas_scope', 'Scope ideas and idea workflow records to the active organization', NOW()),
('20260919_000001_organization_coverage', 'Scope statuses and intake items by workspace', NOW()),
('20260919_000001_organization_cycle_scope', 'Add organization scope to work cycles and snapshots', NOW()),
('20260919_000007_organization_functional_scope', 'Scope feature lifecycle stores and projections by workspace', NOW()),
('20260919_000008_organization_dashboard_widget_scope', 'Scope dashboard directory, subscription and automation widgets by workspace', NOW()),
('20260920_000001_calendar_event_attendees', 'Create calendar_event_attendees table for relational event attendees', NOW()),
('20260920_000002_recurring_rule_generated_count', 'Add generated_count column to recurring_rules table', NOW()),
('20260921_000001_api_client_organization_scope', 'Scope API clients and keys by workspace (TROPATTCRM-606)', NOW()),
('20260926_000001_file_organization_backfill', 'Backfill files.organization_id from the linked task, project or knowledge page', NOW()),
('20260926_000002_user_avatar', 'Add avatar_path, avatar_mime and avatar_updated_at columns to users', NOW()),
('20260927_000001_organization_scope_extended', 'Re-ensure organization_id on every workspace-scoped table (repairs installs that ran an earlier scope migration body)', NOW()),
('20260929_000001_subtask_organization_backfill', 'Backfill tasks.organization_id for subtasks from their parent tasks', NOW()),
('20261001_000001_module_job_contexts', 'Create workspace context and idempotency storage for module jobs', NOW()),
('20261002_000001_connector_primitives', 'Create connector credentials and idempotency tables', NOW()),
('20261013_000001_idempotency_claim_hardening', 'Idempotency keys: actor/organization/request binding, atomic in-flight claims, retention columns', NOW()),
('20261211_000001_project_statuses', 'Create project_statuses table and add project_id column to statuses', NOW()),
('20261212_000001_notification_organization_backfill', 'Backfill notifications.organization_id from the related task or the recipient user workspace', NOW()),
('20261212_000002_knowledge_space_organization_backfill', 'Backfill knowledge_spaces.organization_id from the default workspace', NOW()),
('20261213_000003_task_estimates_updated_at_index', 'Index task estimate update timestamps for delta task sync', NOW()),
('20261217_000001_specifications', 'Create specifications, requirements, changes, delta specs, tasks and events tables', NOW()),
('20261217_000002_agent_memory_scope', 'Scope agent_memory by organization and owner; replace global scope/key uniqueness', NOW()),
('20261217_000003_read_view_permissions', 'Seed read-only *.view permissions for tasks, projects, clients, counterparties, companies and contacts', NOW()),
('20261217_000004_mcp_action_approval', 'Add action tool/hash, expiry and single-use marker columns to approval_requests for MCP destructive action approvals', NOW()),
('20261217_000005_agent_memory_ttl', 'Add expires_at TTL column and index to agent_memory', NOW()),
('20261217_000006_mcp_action_approval_preview', 'Add action preview JSON and credential fingerprint columns to approval_requests', NOW()),
('20261217_000007_oauth_server', 'Create OAuth 2.1 clients, authorization codes and hashed token tables for MCP authorization', NOW()),
('20261217_000008_mcp_action_ledger', 'Create indexed MCP action ledger table for audit, quotas and observability', NOW()),
('20261217_000009_mcp_concurrency_leases', 'Create MCP concurrency lease table for bounded in-flight workspace and credential calls', NOW()),
('20261217_000010_mcp_tasks', 'Create durable MCP Tasks table for asynchronous task-augmented tool calls', NOW()),
('20261217_000011_oauth_cimd_clients', 'Widen OAuth client_id columns to support HTTPS Client ID Metadata Document identifiers', NOW()),
('20261217_000012_mcp_task_progress', 'Add progress counters to MCP Tasks for status updates on long-running operations', NOW()),
('20261217_000013_mcp_task_credential_policy', 'Add encrypted credential policy column to MCP Tasks', NOW()),
('20261218_000001_default_role_permissions', 'Seed baseline permissions for built-in manager and user roles when they are empty', NOW()),
('20261218_000002_agent_experience', 'Create agent_experience table for structured transferable agent experience episodes', NOW()),
('20261218_000003_core_entity_row_version', 'Add row_version optimistic locking columns to counterparties and contacts', NOW()),
('20261218_000004_agent_playbooks', 'Create agent_playbooks table for workspace-scoped custom MCP prompts', NOW()),
('20261218_000005_team_comment_row_version', 'Add row_version optimistic locking columns to teams and comments', NOW()),
('20261218_000006_project_lessons', 'Create project_lessons table for moderated team project lessons', NOW()),
('20261218_000007_recurring_organization_row_version', 'Add row_version optimistic locking columns to recurring_rules and organizations', NOW()),
('20261218_000008_user_row_version', 'Add row_version optimistic locking column to users', NOW()),
('20261218_000009_project_lesson_source_experience', 'Add source_experience_public_id provenance column to project_lessons', NOW()),
('20261218_000010_saved_view_row_version', 'Add row_version optimistic locking column to saved_views', NOW()),
('20261218_000011_extended_entity_row_version', 'Add row_version optimistic locking columns to extended core entities', NOW()),
('20261218_000012_knowledge_lifecycle', 'Create agent_playbook_versions and add superseded/task link lifecycle columns to agent_experience and project_lessons', NOW()),
('20261218_000013_agent_runs', 'Create agent_runs and agent_run_steps tables for durable asynchronous agent orchestration', NOW()),
('20261218_000014_api_key_resource_binding', 'Add bound_resource_type and bound_resource_public_id columns and index to api_keys', NOW()),
('20261010_000001_install_granular_permissions', 'Seed language_pack.install and module.install permissions; grant to settings.manage roles', NOW()),
('20261026_000001_webhook_source_event_id', 'Make webhook outbox inserts idempotent per subscription and source event', NOW()),
('20261027_000001_knowledge_comment_sources', 'Add workspace-scoped idempotency index for imported knowledge comments', NOW()),
('20261028_000001_status_progress_percent', 'Add progress_percent column to statuses table for deterministic workflow progress', NOW()),
('20261105_000001_counterparty_requisites_expansion', 'Widen counterparty tax_inn, tax_kpp, tax_ogrn, tax_ogrnip to VARCHAR(32)', NOW()),
('20261125_000001_task_description_repair', 'Repair damaged task descriptions and restore rich-text formatting', NOW()),
('20261219_000001_snapshot_drift_repair', 'Repair clean-install snapshot drift for statuses.progress_percent, webhook_deliveries.source_event_id, knowledge_comment_sources and install permissions', NOW()),
('20270102_000001_mcp_concurrency_scopes', 'Add parent lock rows table for MCP concurrency scopes', NOW()),
('20270102_000002_agent_swarm_evolution', 'Add repo_scope, lifecycle columns, participant_user_id, and swarm.coordinate permission', NOW()),
('20270102_000003_swarm_coordination_p1', 'Add swarm_watermarks, agent_memory blackboard columns, and dead-agent recovery columns', NOW()),
('20270102_000004_swarm_fulltext_search', 'Add InnoDB FULLTEXT indexes on tasks, knowledge_pages, agent_experience, and project_lessons', NOW()),
('20270102_000005_swarm_enterprise_p3', 'Add FinOps columns, agent_roster, agent_handoffs, and api_keys.proposal_only', NOW()),
('20270102_000006_agent_ergonomics', 'Add state snapshots, anti-loop counters, verification evidences, swarm decisions, taint trust and git links', NOW()),
('20270102_000007_agent_platform_hardening', 'Add mcp_idempotency_keys, api_keys agent identity columns, and trace_id correlation columns', NOW()),
('20270102_000008_swarm_final_polish', 'Add repo_path_policies table for protected path prefixes in swarm coordination', NOW()),
('20270102_000009_swarm_performance_indexes', 'Add composite indexes for agent_swarm_events compaction and swarm_decisions project bundle queries', NOW()),
('20270102_000010_auth_hot_path_indexes', 'Add lookup indexes for api_keys.key_hash, api_keys(client_id, revoked_at), user_roles(user_id, role_id), and role_permissions(role_id, permission_id)', NOW()),
('20270102_000011_core_hot_path_indexes', 'Add lookup indexes for settings(scope, name) and tasks(organization_id, needs_human_triage, deleted_at)', NOW()),
('20270102_000012_swarm_budget_ledger', 'Add agent_budget_reservations table for atomic reserve/settle/release swarm FinOps accounting', NOW());


-- Baseline core permissions
INSERT IGNORE INTO `permissions` (`public_id`, `code`, `title`, `created_at`) VALUES
('prm_ai_admin', 'ai.admin', 'Управление AI-настройками и провайдерами', NOW()),
('prm_ai_manage_cron_jobs', 'ai.manage_cron_jobs', 'Управление AI cron jobs', NOW()),
('prm_ai_manage_prompts', 'ai.manage_prompts', 'Управление AI prompt templates', NOW()),
('prm_ai_use', 'ai.use', 'Использование AI-действий', NOW()),
('prm_analytics_view', 'analytics.view', 'Просмотр аналитики', NOW()),
('prm_ai_use_sensitive_context', 'ai.use_sensitive_context', 'Использование AI с чувствительным контекстом', NOW()),
('prm_ai_view_audit', 'ai.view_audit', 'Просмотр AI usage/audit', NOW()),
('prm_ai_view_cron_results', 'ai.view_cron_results', 'Просмотр результатов AI cron jobs', NOW()),
('prm_api_client_manage', 'api_client.manage', 'Управление API-клиентами и ключами', NOW()),
('prm_api_client_view', 'api_client.view', 'Просмотр API-клиентов и ключей', NOW()),
('prm_approval_manage', 'approval.manage', 'Управление согласованиями', NOW()),
('prm_chat_use', 'chat.use', 'Чат: использование командного чата', NOW()),
('prm_client_manage', 'client.manage', 'Управление клиентами', NOW()),
('prm_client_view', 'client.view', 'Клиенты: просмотр', NOW()),
('prm_counterparty_view', 'counterparty.view', 'Контрагенты: просмотр', NOW()),
('prm_company_view', 'company.view', 'Компании: просмотр', NOW()),
('prm_contact_view', 'contact.view', 'Контакты: просмотр', NOW()),
('prm_company_manage', 'company.manage', 'Управление компаниями', NOW()),
('prm_contact_manage', 'contact.manage', 'Управление контактами', NOW()),
('prm_counterparty_manage', 'counterparty.manage', 'Управление контрагентами', NOW()),
('prm_department_manage', 'department.manage', 'Управление департаментами', NOW()),
('prm_export_manage', 'export.manage', 'Управление экспортом данных', NOW()),
('prm_feature_flag_manage', 'feature_flag.manage', 'Управление feature flags', NOW()),
('prm_finance_rate_manage', 'finance.rate.manage', 'Finance: manage rates, recalculate, lock periods', NOW()),
('prm_finance_rate_view_bill', 'finance.rate.view_bill', 'Finance: view bill rates and margin', NOW()),
('prm_finance_rate_view_cost', 'finance.rate.view_cost', 'Finance: view team costs', NOW()),
('prm_finance_rate_view_own_cost', 'finance.rate.view_own_cost', 'Finance: view own cost', NOW()),
('prm_finance_rate_view_own_payout', 'finance.rate.view_own_payout', 'Finance: view own payout', NOW()),
('prm_finance_ratecard_manage', 'finance.ratecard.manage', 'Finance: manage rate cards and assignments', NOW()),
('prm_idea_manage', 'idea.manage', 'Идеи: создание и управление', NOW()),
('prm_idea_view', 'idea.view', 'Идеи: просмотр', NOW()),
('prm_import_manage', 'import.manage', 'Управление импортом данных', NOW()),
('prm_intake_accept', 'intake.accept', 'Заявки: преобразование в задачу', NOW()),
('prm_intake_create', 'intake.create', 'Заявки: создание', NOW()),
('prm_intake_delete', 'intake.delete', 'Заявки: мягкое удаление', NOW()),
('prm_intake_manage', 'intake.manage', 'Заявки: управление', NOW()),
('prm_intake_view', 'intake.view', 'Заявки: просмотр', NOW()),
('prm_knowledge_admin', 'knowledge.admin', 'Knowledge: administration', NOW()),
('prm_knowledge_analytics_view', 'knowledge.analytics_view', 'Knowledge: analytics', NOW()),
('prm_knowledge_comment', 'knowledge.comment', 'Knowledge: comment pages', NOW()),
('prm_knowledge_create', 'knowledge.create', 'Knowledge: create pages', NOW()),
('prm_knowledge_delete', 'knowledge.delete', 'Knowledge: delete/archive pages', NOW()),
('prm_knowledge_edit', 'knowledge.edit', 'Knowledge: edit pages', NOW()),
('prm_knowledge_export', 'knowledge.export', 'Knowledge: export', NOW()),
('prm_knowledge_import', 'knowledge.import', 'Knowledge: import', NOW()),
('prm_knowledge_manage', 'knowledge.manage', 'Knowledge: manage spaces', NOW()),
('prm_knowledge_own_only', 'knowledge.own_only', 'База знаний: ограничить видимость своими и выданными разделами', NOW()),
('prm_knowledge_permission_manage', 'knowledge.permission_manage', 'Knowledge: manage permissions', NOW()),
('prm_knowledge_publish', 'knowledge.publish', 'Knowledge: publish pages', NOW()),
('prm_knowledge_review', 'knowledge.review', 'Knowledge: review pages', NOW()),
('prm_knowledge_template_manage', 'knowledge.template_manage', 'Knowledge: manage templates', NOW()),
('prm_knowledge_view', 'knowledge.view', 'Knowledge: view published pages', NOW()),
('prm_logs_view', 'logs.view', 'Просмотр логов', NOW()),
('prm_organization_manage', 'organization.manage', 'Управление организациями/рабочими пространствами', NOW()),
('prm_project_manage', 'project.manage', 'Управление проектами', NOW()),
('prm_project_view', 'project.view', 'Проекты: просмотр', NOW()),
('prm_project_own_only', 'project.own_only', 'Проекты: ограничить видимость своими проектами', NOW()),
('prm_recycle_bin_manage', 'recycle_bin.manage', 'Управление корзиной и восстановлением', NOW()),
('prm_role_manage', 'role.manage', 'Управление ролями', NOW()),
('prm_role_view', 'role.view', 'Просмотр ролей', NOW()),
('prm_settings_manage', 'settings.manage', 'Управление настройками', NOW()),
('prm_language_pack_install', 'language_pack.install', 'Install language packs from admin', NOW()),
('prm_module_install', 'module.install', 'Install modules (marketplace, URL, file, register)', NOW()),
('prm_spec_manage', 'spec.manage', 'Спецификации: управление и архивирование', NOW()),
('prm_spec_view', 'spec.view', 'Спецификации: просмотр', NOW()),
('prm_system_update', 'system.update', 'System: manage core updates', NOW()),
('prm_task_manage', 'task.manage', 'Управление задачами', NOW()),
('prm_task_view', 'task.view', 'Задачи: просмотр', NOW()),
('prm_task_own_only', 'task.own_only', 'Задачи: ограничить видимость своими задачами', NOW()),
('prm_team_manage', 'team.manage', 'Управление командами', NOW()),
('prm_user_manage', 'user.manage', 'Управление пользователями', NOW()),
('prm_user_view', 'user.view', 'Просмотр пользователей', NOW()),
('prm_webhook_manage', 'webhook.manage', 'Управление webhooks и доставками', NOW());

CREATE TABLE IF NOT EXISTS `ai_chat_runs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `public_id` VARCHAR(64) NOT NULL UNIQUE,
  `chat_id` BIGINT NOT NULL,
  `actor_user_id` BIGINT NOT NULL,
  `message_public_id` VARCHAR(64) NOT NULL UNIQUE,
  `status` VARCHAR(24) NOT NULL DEFAULT 'queued',
  `state_json` LONGTEXT NOT NULL,
  `step_count` INTEGER NOT NULL DEFAULT 0,
  `lock_token` VARCHAR(64) NULL,
  `locked_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_ai_chat_message` (`chat_id`, `message_public_id`),
  KEY `idx_ai_chat_actor` (`chat_id`, `actor_user_id`, `id`),
  KEY `idx_ai_chat_retention` (`updated_at`, `status`, `locked_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ai_chat_budget_locks` (
  `user_id` BIGINT NOT NULL PRIMARY KEY
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `ai_chat_budget_reservations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `public_id` VARCHAR(64) NOT NULL UNIQUE,
  `user_id` BIGINT NOT NULL,
  `run_public_id` VARCHAR(64) NOT NULL,
  `reserved_tokens` BIGINT NOT NULL,
  `charged_tokens` BIGINT NOT NULL,
  `status` VARCHAR(16) NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `finished_at` DATETIME NULL,
  KEY `idx_ai_chat_budget_user` (`user_id`,`created_at`),
  KEY `idx_ai_chat_budget_active` (`status`,`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `agent_leases` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `organization_id` BIGINT UNSIGNED NOT NULL,
  `resource_key` VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `owner_user_id` BIGINT UNSIGNED NOT NULL,
  `agent_id` VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `run_id` VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `token_hash` VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `generation` BIGINT UNSIGNED NOT NULL,
  `expires_at` BIGINT UNSIGNED NOT NULL,
  `heartbeat_at` BIGINT UNSIGNED NOT NULL,
  `watchdog_handled_generation` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY `uq_agent_lease_resource` (`organization_id`, `resource_key`),
  KEY `idx_agent_lease_expiry` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `agent_lease_runs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `organization_id` BIGINT UNSIGNED NOT NULL,
  `resource_key` VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `owner_user_id` BIGINT UNSIGNED NOT NULL,
  `agent_id` VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `run_id` VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `generation` BIGINT UNSIGNED NOT NULL,
  `claimed_at` BIGINT UNSIGNED NOT NULL,
  UNIQUE KEY `uq_agent_lease_run` (`organization_id`, `resource_key`, `owner_user_id`, `agent_id`, `run_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `agent_journal` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `organization_id` BIGINT UNSIGNED NOT NULL,
  `task_public_id` VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `event_id` VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `operation_id` VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `event_kind` VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `stage` VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `owner_user_id` BIGINT UNSIGNED NOT NULL,
  `agent_id` VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `run_id` VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `generation` BIGINT UNSIGNED NOT NULL,
  `comment_public_id` VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `payload_hash` VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_agent_journal_event` (`organization_id`, `task_public_id`, `event_id`),
  KEY `idx_agent_journal_task` (`organization_id`, `task_public_id`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `specifications` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `public_id` VARCHAR(64) NOT NULL,
  `organization_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `project_id` BIGINT UNSIGNED NULL,
  `slug` VARCHAR(120) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `purpose_markdown` MEDIUMTEXT NULL,
  `status` VARCHAR(24) NOT NULL DEFAULT 'active',
  `revision` INT UNSIGNED NOT NULL DEFAULT 1,
  `requirement_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_by_user_id` BIGINT UNSIGNED NULL,
  `updated_by_user_id` BIGINT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  `row_version` INT UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_specifications_public_id` (`public_id`),
  UNIQUE KEY `uq_specifications_org_slug` (`organization_id`, `slug`),
  KEY `idx_specifications_org_project` (`organization_id`, `project_id`, `status`, `updated_at`),
  KEY `idx_specifications_org_updated` (`organization_id`, `updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `spec_requirements` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `public_id` VARCHAR(64) NOT NULL,
  `organization_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `spec_id` BIGINT UNSIGNED NOT NULL,
  `requirement_key` VARCHAR(96) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `strength` VARCHAR(16) NOT NULL DEFAULT 'must',
  `statement_markdown` MEDIUMTEXT NOT NULL,
  `scenarios_json` MEDIUMTEXT NULL,
  `position` INT UNSIGNED NOT NULL DEFAULT 0,
  `revision` INT UNSIGNED NOT NULL DEFAULT 1,
  `source_change_id` BIGINT UNSIGNED NULL,
  `created_by_user_id` BIGINT UNSIGNED NULL,
  `updated_by_user_id` BIGINT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_spec_requirements_public_id` (`public_id`),
  UNIQUE KEY `uq_spec_requirements_key` (`spec_id`, `requirement_key`),
  KEY `idx_spec_requirements_spec_pos` (`spec_id`, `position`),
  KEY `idx_spec_requirements_org_spec` (`organization_id`, `spec_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `spec_changes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `public_id` VARCHAR(64) NOT NULL,
  `organization_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `project_id` BIGINT UNSIGNED NULL,
  `slug` VARCHAR(120) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `summary` VARCHAR(500) NULL,
  `intent` MEDIUMTEXT NULL,
  `scope_in` MEDIUMTEXT NULL,
  `scope_out` MEDIUMTEXT NULL,
  `approach` MEDIUMTEXT NULL,
  `design_markdown` MEDIUMTEXT NULL,
  `labels_json` TEXT NULL,
  `status` VARCHAR(24) NOT NULL DEFAULT 'draft',
  `created_by_user_id` BIGINT UNSIGNED NULL,
  `updated_by_user_id` BIGINT UNSIGNED NULL,
  `archived_by_user_id` BIGINT UNSIGNED NULL,
  `archived_at` DATETIME NULL,
  `archive_json` LONGTEXT NULL,
  `archive_markdown` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  `row_version` INT UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_spec_changes_public_id` (`public_id`),
  UNIQUE KEY `uq_spec_changes_org_slug` (`organization_id`, `slug`),
  KEY `idx_spec_changes_org_status` (`organization_id`, `status`, `updated_at`),
  KEY `idx_spec_changes_org_project` (`organization_id`, `project_id`, `updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `spec_change_targets` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `public_id` VARCHAR(64) NOT NULL,
  `organization_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `change_id` BIGINT UNSIGNED NOT NULL,
  `spec_id` BIGINT UNSIGNED NULL,
  `target_slug` VARCHAR(120) NOT NULL,
  `title` VARCHAR(255) NULL,
  `purpose_markdown` MEDIUMTEXT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_spec_change_targets_public_id` (`public_id`),
  UNIQUE KEY `uq_spec_change_targets_slug` (`change_id`, `target_slug`),
  KEY `idx_spec_change_targets_change` (`change_id`, `sort_order`),
  KEY `idx_spec_change_targets_spec` (`spec_id`),
  KEY `idx_spec_change_targets_org` (`organization_id`, `change_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `spec_change_deltas` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `public_id` VARCHAR(64) NOT NULL,
  `organization_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `change_id` BIGINT UNSIGNED NOT NULL,
  `target_id` BIGINT UNSIGNED NOT NULL,
  `op` VARCHAR(16) NOT NULL,
  `requirement_key` VARCHAR(96) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `strength` VARCHAR(16) NOT NULL DEFAULT 'must',
  `statement_markdown` MEDIUMTEXT NULL,
  `scenarios_json` MEDIUMTEXT NULL,
  `base_requirement_id` BIGINT UNSIGNED NULL,
  `base_requirement_revision` INT UNSIGNED NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_spec_change_deltas_public_id` (`public_id`),
  UNIQUE KEY `uq_spec_change_deltas_target_key` (`target_id`, `requirement_key`),
  KEY `idx_spec_change_deltas_change` (`change_id`, `target_id`, `sort_order`),
  KEY `idx_spec_change_deltas_org` (`organization_id`, `change_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `spec_change_tasks` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `public_id` VARCHAR(64) NOT NULL,
  `organization_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `change_id` BIGINT UNSIGNED NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `details` TEXT NULL,
  `is_done` TINYINT(1) NOT NULL DEFAULT 0,
  `linked_task_id` BIGINT UNSIGNED NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `created_by_user_id` BIGINT UNSIGNED NULL,
  `updated_by_user_id` BIGINT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_spec_change_tasks_public_id` (`public_id`),
  KEY `idx_spec_change_tasks_change` (`change_id`, `sort_order`, `id`),
  KEY `idx_spec_change_tasks_org` (`organization_id`, `change_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `spec_change_events` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `public_id` VARCHAR(64) NOT NULL,
  `organization_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `change_id` BIGINT UNSIGNED NULL,
  `spec_id` BIGINT UNSIGNED NULL,
  `actor_user_id` BIGINT UNSIGNED NULL,
  `event_type` VARCHAR(64) NOT NULL,
  `payload_json` MEDIUMTEXT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_spec_change_events_public_id` (`public_id`),
  KEY `idx_spec_change_events_change` (`change_id`, `id`),
  KEY `idx_spec_change_events_spec` (`spec_id`, `id`),
  KEY `idx_spec_change_events_org` (`organization_id`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `mcp_concurrency_scopes` (
  `scope_key` VARCHAR(190) NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`scope_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `swarm_watermarks` (
  `organization_id` BIGINT UNSIGNED NOT NULL,
  `swarm_run_id` CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `last_event_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `state_version` BIGINT UNSIGNED NOT NULL DEFAULT 1,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`organization_id`, `swarm_run_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `agent_roster` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `public_id` VARCHAR(64) NOT NULL,
  `organization_id` BIGINT UNSIGNED NOT NULL,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `agent_id` VARCHAR(96) NOT NULL,
  `model` VARCHAR(96) NULL DEFAULT NULL,
  `capabilities_json` TEXT NULL,
  `max_parallel_tasks` INT UNSIGNED NOT NULL DEFAULT 1,
  `last_heartbeat_at` DATETIME NOT NULL,
  `status` VARCHAR(24) NOT NULL DEFAULT 'online',
  UNIQUE KEY `uq_agent_roster_org_agent` (`organization_id`, `agent_id`),
  UNIQUE KEY `uq_agent_roster_public_id` (`public_id`),
  KEY `idx_agent_roster_heartbeat` (`organization_id`, `last_heartbeat_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `agent_budget_reservations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `organization_id` bigint(20) unsigned NOT NULL,
  `swarm_run_id` char(32) NOT NULL,
  `operation_id` varchar(96) NOT NULL,
  `amount_usd` decimal(12,6) NOT NULL DEFAULT 0.000000,
  `settled_usd` decimal(12,6) DEFAULT NULL,
  `state` varchar(16) NOT NULL DEFAULT 'reserved',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_abr_org_run_op` (`organization_id`,`swarm_run_id`,`operation_id`),
  KEY `idx_abr_org_run_state` (`organization_id`,`swarm_run_id`,`state`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `agent_handoffs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `public_id` VARCHAR(64) NOT NULL,
  `organization_id` BIGINT UNSIGNED NOT NULL,
  `task_public_id` VARCHAR(64) NOT NULL,
  `from_agent` VARCHAR(96) NOT NULL,
  `target_role` VARCHAR(32) NOT NULL,
  `summary` TEXT NOT NULL,
  `git_branch` VARCHAR(128) NULL DEFAULT NULL,
  `commit_sha` VARCHAR(64) NULL DEFAULT NULL,
  `changed_files_json` TEXT NULL,
  `verification_commands_json` TEXT NULL,
  `open_questions_json` TEXT NULL,
  `created_by_user_id` BIGINT UNSIGNED NOT NULL,
  `trace_id` CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_agent_handoff_public_id` (`public_id`),
  KEY `idx_agent_handoff_task` (`organization_id`, `task_public_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `task_verification_evidences` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `public_id` VARCHAR(64) NOT NULL,
  `organization_id` BIGINT UNSIGNED NOT NULL,
  `task_id` BIGINT UNSIGNED NOT NULL,
  `actor_user_id` BIGINT UNSIGNED NOT NULL,
  `agent_id` VARCHAR(96) NULL DEFAULT NULL,
  `target_status` VARCHAR(32) NOT NULL,
  `commit_sha` VARCHAR(64) NULL DEFAULT NULL,
  `branch_name` VARCHAR(128) NULL DEFAULT NULL,
  `commands_json` TEXT NULL,
  `exit_code` INT NULL DEFAULT NULL,
  `summary` TEXT NOT NULL,
  `artifacts_json` TEXT NULL,
  `trace_id` CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_tve_public_id` (`public_id`),
  KEY `idx_tve_org_task` (`organization_id`, `task_id`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `swarm_decisions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `public_id` VARCHAR(64) NOT NULL,
  `organization_id` BIGINT UNSIGNED NOT NULL,
  `swarm_run_id` CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
  `project_public_id` VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
  `created_by_user_id` BIGINT UNSIGNED NOT NULL,
  `created_by_agent_id` VARCHAR(96) NULL DEFAULT NULL,
  `title` VARCHAR(200) NOT NULL,
  `context` TEXT NOT NULL,
  `options_json` TEXT NOT NULL,
  `recommended_option_key` VARCHAR(32) NULL DEFAULT NULL,
  `blocking_task_ids_json` TEXT NULL,
  `status` VARCHAR(24) NOT NULL DEFAULT 'open',
  `chosen_option_key` VARCHAR(32) NULL DEFAULT NULL,
  `resolution_note` TEXT NULL,
  `resolved_by_user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `resolved_at` DATETIME NULL DEFAULT NULL,
  `row_version` INT UNSIGNED NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_sd_public_id` (`public_id`),
  KEY `idx_sd_org_status` (`organization_id`, `status`, `id`),
  KEY `idx_sd_run` (`organization_id`, `swarm_run_id`, `status`),
  KEY `idx_sd_org_project` (`organization_id`, `project_public_id`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `task_git_links` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `organization_id` BIGINT UNSIGNED NOT NULL,
  `task_id` BIGINT UNSIGNED NOT NULL,
  `repo_full_name` VARCHAR(160) NOT NULL,
  `branch_name` VARCHAR(160) NULL DEFAULT NULL,
  `pr_number` INT UNSIGNED NULL DEFAULT NULL,
  `pr_url` VARCHAR(512) NULL DEFAULT NULL,
  `head_sha` VARCHAR(64) NULL DEFAULT NULL,
  `ci_status` VARCHAR(24) NOT NULL DEFAULT 'unknown',
  `ci_summary` TEXT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_tgl_org_task_repo_pr` (`organization_id`, `task_id`, `repo_full_name`, `pr_number`),
  KEY `idx_tgl_org_branch` (`organization_id`, `repo_full_name`, `branch_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `mcp_idempotency_keys` (
  `organization_id` BIGINT UNSIGNED NOT NULL,
  `actor_user_id` BIGINT UNSIGNED NOT NULL,
  `idempotency_key` VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tool_name` VARCHAR(96) NOT NULL,
  `request_hash` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `response_json` MEDIUMTEXT NULL,
  `status` VARCHAR(16) NOT NULL DEFAULT 'in_progress',
  `created_at` DATETIME NOT NULL,
  `expires_at` DATETIME NOT NULL,
  PRIMARY KEY (`organization_id`, `actor_user_id`, `idempotency_key`),
  KEY `idx_mik_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `repo_path_policies` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `organization_id` BIGINT UNSIGNED NOT NULL,
  `repo_scope` VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
  `path_prefix` VARCHAR(255) NOT NULL,
  `required_role` VARCHAR(64) NULL DEFAULT NULL,
  `require_human_approval` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_rpp_org_scope_prefix` (`organization_id`, `repo_scope`, `path_prefix`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
