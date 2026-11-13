/*M!999999\- enable the sandbox mode */ 
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*M!100616 SET @OLD_NOTE_VERBOSITY=@@NOTE_VERBOSITY, NOTE_VERBOSITY=0 */;
DROP TABLE IF EXISTS `account_accesses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `account_accesses` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `account_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned NOT NULL,
  `type` enum('permanent','temporary') NOT NULL DEFAULT 'permanent',
  `expires_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_access` (`account_id`,`user_id`),
  KEY `fk_accesses_user` (`user_id`),
  CONSTRAINT `fk_accesses_account` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_accesses_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `accounts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `accounts` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `name` varchar(255) NOT NULL,
  `currency` varchar(10) NOT NULL DEFAULT 'EUR',
  `overdraft` double NOT NULL DEFAULT 0,
  `type` varchar(30) NOT NULL DEFAULT 'standard',
  `event_schedule_id` int(10) unsigned DEFAULT NULL,
  `event_overdraft_limit` decimal(12,2) NOT NULL DEFAULT 0.00,
  `passive_income_paused_at` datetime DEFAULT NULL,
  `passive_income_last_reactivated_at` datetime DEFAULT NULL,
  `income_boost_multiplier` decimal(5,2) NOT NULL DEFAULT 1.00,
  `income_boost_expires_at` datetime DEFAULT NULL,
  `income_boost_label` varchar(60) DEFAULT NULL,
  `frozen` tinyint(1) NOT NULL DEFAULT 0,
  `frozen_reason` varchar(500) DEFAULT NULL,
  `frozen_until` datetime DEFAULT NULL,
  `frozen_by` int(11) DEFAULT NULL,
  `pos_suspended_at` datetime DEFAULT NULL,
  `pos_suspended_until` datetime DEFAULT NULL,
  `pos_suspended_by` int(10) unsigned DEFAULT NULL,
  `pos_suspend_reason` varchar(500) NOT NULL DEFAULT '',
  `deferred_debit_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `disabled_at` datetime DEFAULT NULL,
  `internal` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `cap` double DEFAULT NULL,
  `balance_alert_threshold` decimal(10,2) DEFAULT NULL COMMENT 'Seuil d''alerte de solde : notification envoyée lorsque le solde passe sous ce montant.',
  `interest_rate` decimal(10,5) DEFAULT NULL COMMENT 'Taux annuel brut — ex : 0.03000 = 3 %',
  `hidden_from_owner` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Compte masqué au mineur par un responsable légal (il reste propriétaire mais ne peut plus le consulter)',
  `deferred_debit_day` tinyint(3) unsigned DEFAULT NULL COMMENT 'Jour du mois (1-31) pour le débit différé automatique',
  PRIMARY KEY (`id`),
  KEY `fk_accounts_user` (`user_id`),
  KEY `idx_accounts_internal` (`internal`),
  KEY `idx_accounts_frozen_until` (`frozen_until`),
  KEY `idx_accounts_pos_suspended_until` (`pos_suspended_until`),
  KEY `fk_accounts_pos_suspended_by` (`pos_suspended_by`),
  KEY `idx_accounts_event_schedule` (`event_schedule_id`),
  CONSTRAINT `fk_accounts_event_schedule` FOREIGN KEY (`event_schedule_id`) REFERENCES `event_schedules` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_accounts_pos_suspended_by` FOREIGN KEY (`pos_suspended_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_accounts_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `api_clients`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `api_clients` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `api_key` varchar(64) NOT NULL,
  `api_secret_hash` varchar(255) NOT NULL,
  `status` enum('active','revoked') NOT NULL DEFAULT 'active',
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_api_key` (`api_key`),
  KEY `fk_api_clients_creator` (`created_by`),
  CONSTRAINT `fk_api_clients_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `api_payment_refunds`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `api_payment_refunds` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `payment_id` int(10) unsigned NOT NULL,
  `amount` double NOT NULL,
  `reason` varchar(255) NOT NULL DEFAULT '',
  `refunded_by` int(10) unsigned DEFAULT NULL,
  `refunded_at` datetime NOT NULL DEFAULT current_timestamp(),
  `customer_tx_id` int(10) unsigned DEFAULT NULL COMMENT 'Transaction de crédit côté client',
  `merchant_tx_id` int(10) unsigned DEFAULT NULL COMMENT 'Transaction de débit côté commerçant',
  PRIMARY KEY (`id`),
  KEY `idx_refunds_payment` (`payment_id`),
  KEY `fk_refunds_user` (`refunded_by`),
  CONSTRAINT `fk_refunds_payment` FOREIGN KEY (`payment_id`) REFERENCES `api_payments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_refunds_user` FOREIGN KEY (`refunded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `api_payments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `api_payments` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `api_client_id` int(10) unsigned NOT NULL,
  `card_id` int(10) unsigned DEFAULT NULL,
  `account_id` int(10) unsigned DEFAULT NULL,
  `transaction_id` int(10) unsigned DEFAULT NULL,
  `credit_transaction_id` int(10) unsigned DEFAULT NULL,
  `deferred_debit_id` int(10) unsigned DEFAULT NULL,
  `operation` enum('debit','credit') NOT NULL,
  `amount` double NOT NULL,
  `currency` varchar(10) NOT NULL DEFAULT 'EUR',
  `status` enum('success','failed') NOT NULL,
  `reason` varchar(255) NOT NULL DEFAULT '',
  `comment` varchar(255) NOT NULL DEFAULT '',
  `cancelled_at` datetime DEFAULT NULL,
  `cancelled_by` int(10) unsigned DEFAULT NULL,
  `cancel_reason` varchar(255) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_api_payments_client` (`api_client_id`),
  KEY `idx_api_payments_card` (`card_id`),
  CONSTRAINT `fk_api_payments_client` FOREIGN KEY (`api_client_id`) REFERENCES `api_clients` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `audit_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `audit_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned DEFAULT NULL COMMENT 'Auteur (NULL = cron / système)',
  `action` varchar(60) NOT NULL COMMENT 'Catégorie.événement, ex: account.freeze',
  `target_user_id` int(10) unsigned DEFAULT NULL COMMENT 'Utilisateur cible (si applicable)',
  `target_account_id` int(10) unsigned DEFAULT NULL COMMENT 'Compte cible (si applicable)',
  `details` text DEFAULT NULL COMMENT 'Contexte sérialisé en JSON',
  `ip_address` varchar(45) DEFAULT NULL COMMENT 'IPv4 ou IPv6 (NULL si CLI)',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_audit_user` (`user_id`),
  KEY `idx_audit_action` (`action`),
  KEY `idx_audit_target_user` (`target_user_id`),
  KEY `idx_audit_target_account` (`target_account_id`),
  KEY `idx_audit_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `budgets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `budgets` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `category` varchar(64) NOT NULL,
  `monthly_limit` decimal(12,2) NOT NULL DEFAULT 0.00,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_budget_user_category` (`user_id`,`category`),
  CONSTRAINT `fk_budgets_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `checkbooks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `checkbooks` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `account_id` int(10) unsigned NOT NULL,
  `label` varchar(100) NOT NULL DEFAULT '',
  `status` enum('active','opposed') NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_checkbook_user` (`user_id`),
  KEY `idx_checkbook_account` (`account_id`),
  CONSTRAINT `fk_checkbook_account` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_checkbook_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `checks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `checks` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `checkbook_id` int(10) unsigned NOT NULL,
  `check_number` int(10) unsigned NOT NULL,
  `transaction_id` int(10) unsigned DEFAULT NULL,
  `amount` decimal(12,2) NOT NULL,
  `payee` varchar(150) NOT NULL DEFAULT '',
  `status` enum('emitted','cashed','opposed') NOT NULL DEFAULT 'emitted',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_check_checkbook` (`checkbook_id`),
  KEY `idx_check_transaction` (`transaction_id`),
  CONSTRAINT `fk_check_checkbook` FOREIGN KEY (`checkbook_id`) REFERENCES `checkbooks` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_check_transaction` FOREIGN KEY (`transaction_id`) REFERENCES `transactions` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `conversation_participants`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `conversation_participants` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `conversation_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned NOT NULL,
  `last_read_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_conv_user` (`conversation_id`,`user_id`),
  KEY `fk_cp_user` (`user_id`),
  CONSTRAINT `fk_cp_conversation` FOREIGN KEY (`conversation_id`) REFERENCES `conversations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cp_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `conversations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `conversations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `subject` varchar(255) NOT NULL,
  `type` enum('mod_only','mod_user') NOT NULL DEFAULT 'mod_user',
  `is_closed` tinyint(1) NOT NULL DEFAULT 0,
  `created_by` int(10) unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_conversations_creator` (`created_by`),
  CONSTRAINT `fk_conversations_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `deferred_debits`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `deferred_debits` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `account_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned NOT NULL,
  `card_id` int(10) unsigned DEFAULT NULL COMMENT 'Carte bancaire associée (optionnel — déclenche la vérification du plafond mensuel)',
  `amount` double NOT NULL,
  `category` varchar(100) NOT NULL DEFAULT '',
  `comment` text DEFAULT NULL,
  `operation_date` datetime NOT NULL COMMENT 'Date réelle de l''opération (achat)',
  `period_end_date` date NOT NULL COMMENT 'Date de fin de période (débit effectif)',
  `status` enum('pending','executed','cancelled') NOT NULL DEFAULT 'pending',
  `transaction_id` int(10) unsigned DEFAULT NULL COMMENT 'Transaction créée à l''exécution',
  `executed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_deferred_account` (`account_id`),
  KEY `idx_deferred_status` (`status`),
  KEY `idx_deferred_period_end` (`period_end_date`),
  KEY `fk_deferred_debits_user` (`user_id`),
  KEY `fk_deferred_debits_card` (`card_id`),
  CONSTRAINT `fk_deferred_debits_account` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_deferred_debits_card` FOREIGN KEY (`card_id`) REFERENCES `payment_cards` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_deferred_debits_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `direct_debits`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `direct_debits` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `mandate_number` varchar(35) NOT NULL,
  `scheduled_at` datetime NOT NULL,
  `executed_at` datetime DEFAULT NULL,
  `amount` double NOT NULL,
  `motif` varchar(255) DEFAULT NULL,
  `reject_reason` varchar(500) DEFAULT NULL,
  `from_account_id` int(10) unsigned DEFAULT NULL COMMENT 'NULL = banque (pas de compte créditeur)',
  `to_account_id` int(10) unsigned NOT NULL COMMENT 'Compte débité',
  `debit_tx_id` int(10) unsigned DEFAULT NULL,
  `credit_tx_id` int(10) unsigned DEFAULT NULL,
  `status` enum('scheduled','success','failed','cancelled','rejected') NOT NULL DEFAULT 'scheduled',
  `retry_count` tinyint(1) NOT NULL DEFAULT 0 COMMENT '0 = jamais réexécuté, 1 = déjà réexécuté (limite atteinte)',
  `created_by` int(10) unsigned NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_dd_status` (`status`),
  KEY `idx_dd_scheduled` (`scheduled_at`),
  KEY `idx_dd_to_account` (`to_account_id`),
  KEY `idx_dd_from_account` (`from_account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `event_account_upgrades`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `event_account_upgrades` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `account_id` int(10) unsigned NOT NULL,
  `upgrade_key` varchar(64) NOT NULL,
  `quantity` int(10) unsigned NOT NULL DEFAULT 0,
  `level` int(10) unsigned NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_event_upgrade_account_key` (`account_id`,`upgrade_key`),
  KEY `idx_event_upgrade_account` (`account_id`),
  KEY `idx_event_upgrade_key` (`upgrade_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `event_schedules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `event_schedules` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(180) NOT NULL,
  `start_at` datetime NOT NULL,
  `end_at` datetime NOT NULL,
  `created_by` int(10) unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_event_schedules_window` (`start_at`,`end_at`),
  KEY `idx_event_schedules_created_by` (`created_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `exchange_rates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `exchange_rates` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `base_currency` varchar(10) NOT NULL,
  `target_currency` varchar(10) NOT NULL,
  `rate` decimal(20,10) NOT NULL,
  `fetched_at` datetime NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pair` (`base_currency`,`target_currency`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `expense_split_participants`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `expense_split_participants` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `split_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `payment_request_id` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_split_part_split` (`split_id`),
  KEY `idx_split_part_user` (`user_id`),
  KEY `idx_split_part_pr` (`payment_request_id`),
  CONSTRAINT `fk_split_part_pr` FOREIGN KEY (`payment_request_id`) REFERENCES `payment_requests` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_split_part_split` FOREIGN KEY (`split_id`) REFERENCES `expense_splits` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_split_part_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `expense_splits`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `expense_splits` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `transaction_id` int(10) unsigned NOT NULL,
  `account_id` int(10) unsigned NOT NULL,
  `created_by` int(10) unsigned NOT NULL,
  `total_amount` decimal(12,2) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_expense_splits_tx` (`transaction_id`),
  KEY `idx_expense_splits_account` (`account_id`),
  KEY `idx_expense_splits_creator` (`created_by`),
  CONSTRAINT `fk_expense_split_account` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_expense_split_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_expense_split_tx` FOREIGN KEY (`transaction_id`) REFERENCES `transactions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `feature_flags`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `feature_flags` (
  `flag_key` varchar(60) NOT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT 1,
  `label` varchar(120) NOT NULL,
  `description` varchar(255) NOT NULL DEFAULT '',
  `category` varchar(40) NOT NULL DEFAULT 'general',
  `updated_by` int(10) unsigned DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`flag_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `friendships`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `friendships` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `requester_id` int(10) unsigned NOT NULL,
  `recipient_id` int(10) unsigned NOT NULL,
  `status` enum('pending','accepted','refused','cancelled') NOT NULL DEFAULT 'pending',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_friendship` (`requester_id`,`recipient_id`),
  KEY `idx_friendships_recipient` (`recipient_id`),
  KEY `idx_friendships_status` (`status`),
  CONSTRAINT `fk_friendship_recipient` FOREIGN KEY (`recipient_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_friendship_requester` FOREIGN KEY (`requester_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `guardianships`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `guardianships` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `minor_user_id` int(10) unsigned NOT NULL COMMENT 'Utilisateur mineur',
  `guardian_user_id` int(10) unsigned NOT NULL COMMENT 'Responsable légal (adulte)',
  `created_by` int(10) unsigned NOT NULL DEFAULT 0 COMMENT 'ID du modérateur créateur',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_guardianship` (`minor_user_id`,`guardian_user_id`),
  KEY `fk_g_guardian` (`guardian_user_id`),
  CONSTRAINT `fk_g_guardian` FOREIGN KEY (`guardian_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_g_minor` FOREIGN KEY (`minor_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `loan_installments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `loan_installments` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `loan_id` int(10) unsigned NOT NULL,
  `due_date` date NOT NULL COMMENT 'Date d''échéance',
  `amount` decimal(15,2) NOT NULL COMMENT 'Montant de la mensualité',
  `principal` decimal(15,2) NOT NULL DEFAULT 0.00 COMMENT 'Part capital de la mensualité',
  `interest` decimal(15,2) NOT NULL DEFAULT 0.00 COMMENT 'Part intérêts de la mensualité',
  `penalty` decimal(15,2) NOT NULL DEFAULT 0.00,
  `status` enum('pending','paid','failed','cancelled','refunded') NOT NULL DEFAULT 'pending',
  `paid_at` datetime DEFAULT NULL,
  `transaction_id` int(10) unsigned DEFAULT NULL COMMENT 'Transaction de débit générée',
  `refund_tx_id` int(10) unsigned DEFAULT NULL COMMENT 'Transaction de remboursement de la mensualité',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_installments_loan` (`loan_id`),
  KEY `idx_installments_status` (`status`),
  KEY `idx_installments_due` (`due_date`),
  CONSTRAINT `fk_installments_loan` FOREIGN KEY (`loan_id`) REFERENCES `loans` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `loan_simulations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `loan_simulations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `loan_type` varchar(30) NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `months` smallint(5) unsigned NOT NULL,
  `annual_rate` decimal(7,4) NOT NULL COMMENT 'Taux annuel en % (ex: 5.5000)',
  `monthly_payment` decimal(15,2) NOT NULL,
  `total_cost` decimal(15,2) NOT NULL,
  `total_interest` decimal(15,2) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_loan_sim_user` (`user_id`),
  CONSTRAINT `fk_loan_sim_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `loans`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `loans` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `account_id` int(10) unsigned DEFAULT NULL COMMENT 'Compte de prélèvement (NULL = compte initial supprimé, à réaffecter par la modération)',
  `user_id` int(10) unsigned NOT NULL COMMENT 'Propriétaire du compte au moment de l''octroi',
  `loan_type` varchar(30) NOT NULL,
  `amount` decimal(15,2) NOT NULL COMMENT 'Capital total accordé',
  `annual_rate` decimal(7,4) NOT NULL COMMENT 'Taux annuel en % (ex : 5.5000)',
  `amount_repaid` decimal(15,2) NOT NULL DEFAULT 0.00 COMMENT 'Montant déjà remboursé',
  `status` enum('pending_acceptance','active','rejected','closed','cancelled') NOT NULL DEFAULT 'pending_acceptance',
  `granted_by` int(10) unsigned NOT NULL COMMENT 'ID du modérateur',
  `notes` text DEFAULT NULL COMMENT 'Notes internes de la modération',
  `disburse_funds` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'Si 1, les fonds sont versés sur le compte à l''acceptation',
  `granted_at` datetime NOT NULL DEFAULT current_timestamp(),
  `accepted_at` datetime DEFAULT NULL,
  `rejected_at` datetime DEFAULT NULL,
  `closed_at` datetime DEFAULT NULL,
  `credit_tx_id` int(10) unsigned DEFAULT NULL COMMENT 'Transaction de crédit initial',
  `cancel_tx_id` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_loans_account` (`account_id`),
  KEY `idx_loans_user` (`user_id`),
  KEY `idx_loans_status` (`status`),
  KEY `fk_loans_granted` (`granted_by`),
  CONSTRAINT `fk_loans_account` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_loans_granted` FOREIGN KEY (`granted_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_loans_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `login_rate_limits`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `login_rate_limits` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `ip_address` varchar(45) NOT NULL COMMENT 'IPv4 ou IPv6',
  `attempts` tinyint(3) unsigned NOT NULL DEFAULT 1 COMMENT 'Tentatives échouées dans la fenêtre active',
  `window_start` datetime NOT NULL COMMENT 'Début de la fenêtre glissante (15 min)',
  `blocked_until` datetime DEFAULT NULL COMMENT 'Fin du blocage (30 min après le 5e échec)',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ip` (`ip_address`),
  KEY `idx_blocked` (`blocked_until`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mandates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `mandates` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `number` varchar(35) NOT NULL,
  `emitter_account_id` int(10) unsigned DEFAULT NULL COMMENT 'Compte pro à créditer (NULL = mandat émis par la banque)',
  `recipient_account_id` int(10) unsigned NOT NULL COMMENT 'Compte à débiter',
  `description` varchar(255) NOT NULL DEFAULT '',
  `amount` double NOT NULL,
  `type` enum('one_time','recurring') NOT NULL DEFAULT 'one_time',
  `interval_days` int(10) unsigned DEFAULT NULL COMMENT 'Intervalle en jours si récurrent',
  `execution_day` tinyint(3) unsigned DEFAULT NULL COMMENT 'Jour fixe du mois (1-31) pour les mandats récurrents à date fixe',
  `status` enum('active','executed','revoked') NOT NULL DEFAULT 'active',
  `created_by` int(10) unsigned NOT NULL DEFAULT 0 COMMENT 'Modérateur créateur',
  `last_executed_at` datetime DEFAULT NULL COMMENT 'Dernière exécution',
  `next_execution_at` datetime DEFAULT NULL COMMENT 'Prochaine exécution planifiée',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `number` (`number`),
  KEY `idx_mandate_emitter` (`emitter_account_id`),
  KEY `idx_mandate_recipient` (`recipient_account_id`),
  KEY `idx_mandate_status` (`status`),
  CONSTRAINT `fk_mandate_emitter` FOREIGN KEY (`emitter_account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_mandate_recipient` FOREIGN KEY (`recipient_account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chk_mandate_execution_day` CHECK (`execution_day` is null or `execution_day` >= 1 and `execution_day` <= 31)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `messages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `messages` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `conversation_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned NOT NULL,
  `body` text NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_messages_conversation` (`conversation_id`),
  KEY `fk_messages_user` (`user_id`),
  CONSTRAINT `fk_messages_conversation` FOREIGN KEY (`conversation_id`) REFERENCES `conversations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_messages_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `migrations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) NOT NULL,
  `batch` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `notifications` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `type` varchar(60) NOT NULL,
  `title` varchar(255) NOT NULL,
  `body` text DEFAULT NULL,
  `link` varchar(255) DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_notif_user_read` (`user_id`,`is_read`),
  CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `overdraft_authorizations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `overdraft_authorizations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `account_id` int(10) unsigned NOT NULL,
  `moderator_id` int(10) unsigned NOT NULL,
  `extra_limit` decimal(12,2) NOT NULL DEFAULT 0.00,
  `reason` varchar(500) NOT NULL DEFAULT '',
  `start_date` date NOT NULL,
  `end_date` date DEFAULT NULL,
  `revoked_at` datetime DEFAULT NULL,
  `revoked_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_oa_revoker` (`revoked_by`),
  KEY `idx_oa_account` (`account_id`),
  KEY `idx_oa_moderator` (`moderator_id`),
  KEY `idx_oa_active` (`account_id`,`revoked_at`,`start_date`,`end_date`),
  CONSTRAINT `fk_oa_account` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_oa_moderator` FOREIGN KEY (`moderator_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_oa_revoker` FOREIGN KEY (`revoked_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `password_resets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `password_resets` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `token_hash` varchar(255) NOT NULL,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_token_hash` (`token_hash`(64)),
  KEY `idx_user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `payment_cards`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payment_cards` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `account_id` int(10) unsigned NOT NULL,
  `card_number` varchar(19) NOT NULL,
  `last4` char(4) NOT NULL,
  `label` varchar(100) NOT NULL DEFAULT '',
  `expires_at` date DEFAULT NULL COMMENT 'Date d''expiration de la carte (dernier jour du mois). NULL = sans expiration.',
  `monthly_limit` double unsigned DEFAULT NULL COMMENT 'Plafond mensuel de dépense en devise du compte. NULL = illimité.',
  `monthly_spent_override` decimal(15,2) DEFAULT NULL COMMENT 'Valeur manuelle du montant dépensé ce mois (modération)',
  `monthly_spent_override_month` char(7) DEFAULT NULL COMMENT 'Mois de validité de l''override, format YYYY-MM',
  `monthly_reset_at` datetime DEFAULT NULL COMMENT 'Dernière remise à zéro du plafond mensuel (NULL = jamais remis à zéro → borne = 1er du mois)',
  `status` enum('active','blocked') NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_card_number` (`card_number`),
  KEY `idx_card_user` (`user_id`),
  KEY `idx_card_account` (`account_id`),
  CONSTRAINT `fk_cards_account` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cards_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `payment_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payment_requests` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `requester_id` int(10) unsigned NOT NULL COMMENT 'Utilisateur qui demande l''argent',
  `recipient_id` int(10) unsigned NOT NULL COMMENT 'Utilisateur à qui on demande',
  `from_account_id` int(10) unsigned DEFAULT NULL COMMENT 'Compte créditeur (du demandeur)',
  `to_account_id` int(10) unsigned DEFAULT NULL COMMENT 'Compte débiteur (du payeur, défini au moment du paiement)',
  `transfer_id` int(10) unsigned DEFAULT NULL COMMENT 'Virement généré lors du paiement',
  `amount` decimal(12,2) NOT NULL,
  `currency` varchar(10) NOT NULL DEFAULT 'EUR',
  `motif` varchar(255) NOT NULL DEFAULT '',
  `status` enum('pending','paid','refused','cancelled','expired') NOT NULL DEFAULT 'pending',
  `expires_at` datetime DEFAULT NULL COMMENT 'Date d''expiration automatique',
  `paid_at` datetime DEFAULT NULL,
  `refused_at` datetime DEFAULT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_pr_requester` (`requester_id`),
  KEY `idx_pr_recipient` (`recipient_id`),
  KEY `idx_pr_status` (`status`),
  KEY `idx_pr_expires_at` (`expires_at`),
  KEY `fk_pr_from_account` (`from_account_id`),
  KEY `fk_pr_transfer` (`transfer_id`),
  CONSTRAINT `fk_pr_from_account` FOREIGN KEY (`from_account_id`) REFERENCES `accounts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_pr_recipient` FOREIGN KEY (`recipient_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pr_requester` FOREIGN KEY (`requester_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pr_transfer` FOREIGN KEY (`transfer_id`) REFERENCES `transfers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pos_status`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `pos_status` (
  `id` tinyint(3) unsigned NOT NULL,
  `disabled_at` datetime DEFAULT NULL,
  `disabled_until` datetime DEFAULT NULL,
  `disabled_by` int(10) unsigned DEFAULT NULL,
  `reason` varchar(500) NOT NULL DEFAULT '',
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_pos_status_user` (`disabled_by`),
  CONSTRAINT `fk_pos_status_user` FOREIGN KEY (`disabled_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `recurring_transfers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `recurring_transfers` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `from_account_id` int(10) unsigned NOT NULL,
  `to_account_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned NOT NULL,
  `amount` double NOT NULL,
  `motif` varchar(255) NOT NULL DEFAULT '',
  `status` enum('active','cancelled') NOT NULL DEFAULT 'active',
  `interval_days` int(10) unsigned NOT NULL,
  `next_execution_at` datetime NOT NULL,
  `last_executed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_rec_tr_from` (`from_account_id`),
  KEY `fk_rec_tr_to` (`to_account_id`),
  KEY `fk_rec_tr_user` (`user_id`),
  KEY `idx_rec_tr_status_next` (`status`,`next_execution_at`),
  CONSTRAINT `fk_rec_tr_from` FOREIGN KEY (`from_account_id`) REFERENCES `accounts` (`id`),
  CONSTRAINT `fk_rec_tr_to` FOREIGN KEY (`to_account_id`) REFERENCES `accounts` (`id`),
  CONSTRAINT `fk_rec_tr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `savings_interests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `savings_interests` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `account_id` int(10) unsigned NOT NULL,
  `account_type` varchar(32) NOT NULL DEFAULT 'savings' COMMENT 'Type de compte au moment du calcul',
  `year` smallint(5) unsigned NOT NULL COMMENT 'Année concernée',
  `rate` decimal(10,5) NOT NULL COMMENT 'Taux appliqué',
  `calculated_amount` decimal(65,2) NOT NULL COMMENT 'Montant calculé au prorata temporis',
  `max_amount` decimal(65,2) NOT NULL COMMENT 'Maximum théorique autorisé',
  `confirmed_amount` decimal(65,2) DEFAULT NULL COMMENT 'Montant effectivement versé après confirmation',
  `status` enum('pending','confirmed','rejected') NOT NULL DEFAULT 'pending',
  `transaction_id` int(10) unsigned DEFAULT NULL COMMENT 'Transaction de versement créée lors de la confirmation',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `confirmed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_interest_account` (`account_id`),
  KEY `idx_interest_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `savings_rates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `savings_rates` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `account_type` varchar(32) NOT NULL DEFAULT 'savings' COMMENT 'Type de compte auquel ce taux s''applique',
  `rate` decimal(5,4) NOT NULL COMMENT 'Taux annuel brut — ex : 0.0300 = 3 %',
  `set_by` int(10) unsigned NOT NULL COMMENT 'Identifiant du modérateur',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_rate_created` (`created_at`),
  KEY `idx_rate_type` (`account_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `supervisor_habilitations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supervisor_habilitations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `supervisor_id` int(10) unsigned NOT NULL,
  `feature_key` varchar(60) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_supervisor_habilitations_supervisor_feature` (`supervisor_id`,`feature_key`),
  KEY `idx_supervisor_habilitations_supervisor` (`supervisor_id`),
  KEY `idx_supervisor_habilitations_feature` (`feature_key`),
  CONSTRAINT `fk_supervisor_habilitations_supervisor` FOREIGN KEY (`supervisor_id`) REFERENCES `supervisors` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `supervisors`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supervisors` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `first_name` varchar(100) NOT NULL,
  `last_name` varchar(100) NOT NULL,
  `supervisor_id` varchar(64) NOT NULL COMMENT 'Identifiant de connexion unique',
  `pin_hash` varchar(255) NOT NULL COMMENT 'Bcrypt du code PIN',
  `status` enum('active','disabled') NOT NULL DEFAULT 'active',
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_supervisors_supervisor_id` (`supervisor_id`),
  KEY `fk_supervisors_created_by` (`created_by`),
  CONSTRAINT `fk_supervisors_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ticket_messages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_messages` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `ticket_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned NOT NULL,
  `is_staff` tinyint(1) NOT NULL DEFAULT 0,
  `body` text NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_tmsg_ticket` (`ticket_id`),
  KEY `fk_tmsg_user` (`user_id`),
  CONSTRAINT `fk_tmsg_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tmsg_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tickets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tickets` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `type` varchar(60) NOT NULL,
  `subject` varchar(255) NOT NULL,
  `status` varchar(30) NOT NULL DEFAULT 'open',
  `account_id` int(10) unsigned DEFAULT NULL,
  `priority` varchar(20) NOT NULL DEFAULT 'normal',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_ticket_user` (`user_id`),
  KEY `fk_ticket_account` (`account_id`),
  CONSTRAINT `fk_ticket_account` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ticket_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `transactions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `transactions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `account_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned NOT NULL DEFAULT 0,
  `card_id` int(10) unsigned DEFAULT NULL COMMENT 'Carte bancaire associée (facultatif — liaison informative)',
  `check_id` int(10) unsigned DEFAULT NULL COMMENT 'Chèque associé (paiement par chèque — en attente de confirmation)',
  `type` enum('income','expense') NOT NULL,
  `amount` double NOT NULL,
  `category` varchar(100) NOT NULL DEFAULT '',
  `comment` text DEFAULT NULL,
  `scheduled_at` datetime DEFAULT NULL,
  `excluded_from_budget` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_transactions_card` (`card_id`),
  KEY `idx_tx_scheduled_at` (`scheduled_at`),
  KEY `idx_tx_account_scheduled` (`account_id`,`scheduled_at`),
  KEY `idx_tx_excluded_from_budget` (`excluded_from_budget`),
  KEY `fk_transactions_check` (`check_id`),
  CONSTRAINT `fk_transactions_account` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_transactions_card` FOREIGN KEY (`card_id`) REFERENCES `payment_cards` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_transactions_check` FOREIGN KEY (`check_id`) REFERENCES `checks` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `transfers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `transfers` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `from_account_id` int(10) unsigned NOT NULL,
  `to_account_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned NOT NULL,
  `amount` double NOT NULL,
  `from_currency` varchar(10) DEFAULT NULL,
  `to_currency` varchar(10) DEFAULT NULL,
  `exchange_rate` decimal(20,10) DEFAULT NULL,
  `converted_amount` double DEFAULT NULL,
  `motif` varchar(255) NOT NULL DEFAULT '',
  `status` enum('scheduled','success','failed','cancelled') NOT NULL DEFAULT 'success',
  `scheduled_at` datetime DEFAULT NULL,
  `executed_at` datetime DEFAULT NULL,
  `debit_tx_id` int(10) unsigned NOT NULL DEFAULT 0,
  `credit_tx_id` int(10) unsigned NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_transfers_from` (`from_account_id`),
  KEY `fk_transfers_to` (`to_account_id`),
  KEY `fk_transfers_user` (`user_id`),
  KEY `idx_transfers_status_scheduled` (`status`,`scheduled_at`),
  CONSTRAINT `fk_transfers_from` FOREIGN KEY (`from_account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_transfers_to` FOREIGN KEY (`to_account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_transfers_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(80) NOT NULL,
  `email` varchar(255) NOT NULL,
  `account_number` varchar(20) DEFAULT NULL,
  `pin_hash` varchar(255) DEFAULT NULL,
  `pin_must_change` tinyint(1) NOT NULL DEFAULT 0,
  `password` varchar(255) NOT NULL,
  `global_role` enum('user','moderator') NOT NULL DEFAULT 'user',
  `status` enum('active','suspended','banned') NOT NULL DEFAULT 'active',
  `suspended_until` datetime DEFAULT NULL,
  `birth_date` date DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `is_professional` tinyint(1) NOT NULL DEFAULT 0,
  `company_name` varchar(255) DEFAULT NULL,
  `siret` char(14) DEFAULT NULL,
  `pos_suspended_at` datetime DEFAULT NULL,
  `pos_suspended_until` datetime DEFAULT NULL,
  `pos_suspended_by` int(10) unsigned DEFAULT NULL,
  `pos_suspend_reason` varchar(500) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`),
  UNIQUE KEY `account_number` (`account_number`),
  KEY `fk_users_pos_suspended_by` (`pos_suspended_by`),
  CONSTRAINT `fk_users_pos_suspended_by` FOREIGN KEY (`pos_suspended_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*M!100616 SET NOTE_VERBOSITY=@OLD_NOTE_VERBOSITY */;

/*M!999999\- enable the sandbox mode */ 
SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (1,'2026_11_13_000000_legacy_baseline',1);
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;
