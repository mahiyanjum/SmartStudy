<?php
// group_action.php - create / join / leave / delete study groups
session_start();
require_once 'config/db.php';
require_once 'includes/auth_check.php';

function go(string $type, string $msg, string $to = 'groups.php'): void
{
    flash_set($type, $msg);
    header('Location: ' . $to);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: groups.php');
    exit();
}
if (!csrf_valid()) {
    go('error', 'Your session expired. Please try again.');
}

$me      = (int)$_SESSION['user_id'];
$isAdmin = ($_SESSION['role'] ?? '') === 'admin';
$action  = $_POST['action'] ?? '';
$groupId = (int)($_POST['group_id'] ?? 0);

try {
    switch ($action) {

        case 'create':
            $name = trim($_POST['group_name'] ?? '');
            $desc = trim($_POST['description'] ?? '');
            if (mb_strlen($name) < 3 || mb_strlen($name) > 100) {
                go('error', 'Group name must be between 3 and 100 characters.');
            }
            if (mb_strlen($desc) > 1000) {
                go('error', 'Description is too long (max 1000 characters).');
            }

            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO `groups` (group_name, description, created_by) VALUES (?, ?, ?)')
                ->execute([$name, $desc, $me]);
            $newId = (int)$pdo->lastInsertId();
            // the creator is automatically the first member
            $pdo->prepare('INSERT INTO group_members (group_id, user_id) VALUES (?, ?)')->execute([$newId, $me]);
            $pdo->commit();

            go('success', 'Group "' . $name . '" created. You are the first member!');

        case 'join':
            $chk = $pdo->prepare('SELECT 1 FROM `groups` WHERE group_id = ?');
            $chk->execute([$groupId]);
            if (!$chk->fetchColumn()) {
                go('error', 'That group no longer exists.');
            }
            $already = $pdo->prepare('SELECT 1 FROM group_members WHERE group_id = ? AND user_id = ?');
            $already->execute([$groupId, $me]);
            if (!$already->fetchColumn()) {
                $pdo->prepare('INSERT INTO group_members (group_id, user_id) VALUES (?, ?)')->execute([$groupId, $me]);
            }
            go('success', 'You joined the group.', 'group_view.php?id=' . $groupId);

        case 'leave':
            $pdo->prepare('DELETE FROM group_members WHERE group_id = ? AND user_id = ?')->execute([$groupId, $me]);
            go('success', 'You left the group.');

        case 'delete':
            $own = $pdo->prepare('SELECT created_by FROM `groups` WHERE group_id = ?');
            $own->execute([$groupId]);
            $row = $own->fetch();
            if (!$row) {
                go('error', 'That group no longer exists.');
            }
            if (!$isAdmin && (int)$row['created_by'] !== $me) {
                go('error', 'Only the group creator or an admin can delete a group.');
            }
            $pdo->prepare('DELETE FROM `groups` WHERE group_id = ?')->execute([$groupId]);
            go('success', 'Group deleted.');

        default:
            go('error', 'Unknown action.');
    }
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    @file_put_contents(__DIR__ . '/logs/app_error.log', '[' . date('Y-m-d H:i:s') . '] group_action: ' . $e->getMessage() . PHP_EOL, FILE_APPEND);
    go('error', 'Database error. Did you run database_update.sql? (details in logs/app_error.log)');
}
