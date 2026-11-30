-- SmartStudy: database update  (run ONCE in phpMyAdmin -> smartstudy_db -> SQL tab)
-- Safe to run on your current database. It does NOT delete users, notes, quizzes or flashcards.

-- 1) Email verification + OTP support ------------------------------------
ALTER TABLE `users`
  ADD COLUMN `email_verified` TINYINT(1) NOT NULL DEFAULT 0 AFTER `role`,
  ADD COLUMN `otp_attempts` TINYINT NOT NULL DEFAULT 0 AFTER `otp_expires`,
  MODIFY `otp_code` VARCHAR(64) DEFAULT NULL;   -- OTPs are now stored as a hash

-- Accounts that already exist keep working (they will still get a login code by email)
UPDATE `users` SET `email_verified` = 1, `otp_code` = NULL, `otp_expires` = NULL;

-- 2) Study groups: one table (`groups`) + no duplicate memberships -------
-- remove the repeated "joined" rows (keep the oldest one per user per group)
DELETE gm1 FROM `group_members` gm1
  INNER JOIN `group_members` gm2
     ON gm1.group_id = gm2.group_id AND gm1.user_id = gm2.user_id AND gm1.member_id > gm2.member_id;

ALTER TABLE `group_members`
  ADD UNIQUE KEY `uniq_group_user` (`group_id`, `user_id`);

-- chat messages now belong to a real group and a real user
ALTER TABLE `group_messages`
  ADD KEY `group_id` (`group_id`),
  ADD KEY `user_id` (`user_id`),
  ADD CONSTRAINT `group_messages_ibfk_1` FOREIGN KEY (`group_id`) REFERENCES `groups` (`group_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `group_messages_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

-- The old `study_groups` table is no longer used by the code (the page now uses `groups`).
-- Optional clean-up once you have checked that groups work:
-- DROP TABLE `study_groups`;

-- 3) Make an existing account a teacher/admin (optional) -----------------
-- New teachers can also register with the invite code from config/app_config.php.
-- UPDATE `users` SET `role` = 'admin' WHERE `email` = 'your_email@example.com';
