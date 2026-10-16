<?php
declare(strict_types=1);

function administrator(): bool {
    $u=user();
    return $u && (bool)query("SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=? AND r.name='Administrator' LIMIT 1",[$u['id']])->fetchColumn();
}
function requireAdministrator(): array {
    $u=requireUser();
    if(!administrator()) throw new RuntimeException('Only administrators can manage users.',403);
    return $u;
}
function lockAdministratorRoles(): array {
    // Serialize all role changes/deletions so concurrent requests cannot remove the last administrator.
    $roles=query("SELECT id FROM roles WHERE name='Administrator' ORDER BY id FOR UPDATE")->fetchAll(PDO::FETCH_COLUMN);
    if(!$roles) throw new RuntimeException('Administrator role is not configured.');
    return $roles;
}
function updateUserAdministrator(string $id,bool $enabled): void {
    $actor=requireAdministrator();
    if(!validId($id)) throw new InvalidArgumentException('Invalid user.');
    if(strcasecmp($id,$actor['id'])===0) throw new InvalidArgumentException('Ask another administrator to change your own administrator role.');
    transaction(function()use($actor,$id,$enabled){
        $roles=lockAdministratorRoles();
        requireAdministrator(); // Recheck after obtaining the serialization lock.
        $target=query('SELECT id,login,repository_id FROM users WHERE id=? FOR UPDATE',[$id])->fetch();
        if(!$target) throw new InvalidArgumentException('User not found.');
        $isAdmin=(bool)query("SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=? AND r.name='Administrator' LIMIT 1",[$id])->fetchColumn();
        if(!$enabled && $isAdmin && (int)query("SELECT COUNT(DISTINCT ur.user_id) FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE r.name='Administrator'")->fetchColumn()<=1)
            throw new InvalidArgumentException('The last administrator cannot be removed.');
        if($enabled && !$isAdmin) {
            $role=query("SELECT id FROM roles WHERE name='Administrator' AND (repository_id=? OR repository_id IS NULL) ORDER BY id LIMIT 1",[$target['repository_id']])->fetchColumn();
            if(!$role) $role=$roles[0]; // Administrator permissions are global, as in the existing CLI.
            query('INSERT INTO user_roles(user_id,role_id) VALUES (?,?)',[$id,$role]);
        } elseif(!$enabled) {
            foreach($roles as $role) query('DELETE FROM user_roles WHERE user_id=? AND role_id=?',[$id,$role]);
        }
        error_log('LogoManager user administration: actor='.$actor['id'].' target='.$id.' administrator='.($enabled?'1':'0'));
    });
}
function deleteManagedUser(string $id,string $confirmation): void {
    $actor=requireAdministrator();
    if(!validId($id)) throw new InvalidArgumentException('Invalid user.');
    if(strcasecmp($id,$actor['id'])===0) throw new InvalidArgumentException('You cannot delete your own account.');
    transaction(function()use($actor,$id,$confirmation){
        lockAdministratorRoles();
        requireAdministrator();
        $target=query('SELECT id,login FROM users WHERE id=? FOR UPDATE',[$id])->fetch();
        if(!$target) throw new InvalidArgumentException('User not found.');
        if(!hash_equals($target['login'],$confirmation)) throw new InvalidArgumentException('Type the exact username to confirm deletion.');
        $isAdmin=(bool)query("SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=? AND r.name='Administrator' LIMIT 1",[$id])->fetchColumn();
        if($isAdmin && (int)query("SELECT COUNT(DISTINCT ur.user_id) FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE r.name='Administrator'")->fetchColumn()<=1)
            throw new InvalidArgumentException('The last administrator cannot be deleted.');
        // Preserve community content while removing its foreign-key reference to the deleted account.
        query('UPDATE suggestions SET user_id=NULL WHERE user_id=?',[$id]);
        query('UPDATE messages SET user_id=NULL WHERE user_id=?',[$id]);
        query('UPDATE logos SET creator_id=NULL WHERE creator_id=?',[$id]);
        query('DELETE FROM user_roles WHERE user_id=?',[$id]);
        query('DELETE FROM users WHERE id=?',[$id]);
        error_log('LogoManager user administration: actor='.$actor['id'].' target='.$id.' deleted=1');
    });
}
function userAdminAction(): void {
    requireAdministrator();
    $id=input('user_id',36);
    if(input('action',30)==='user-delete') deleteManagedUser($id,input('confirm_login',760,false));
    else {
        $enabled=input('enabled',1);
        if(!in_array($enabled,['0','1'],true)) throw new InvalidArgumentException('Invalid role selection.');
        updateUserAdministrator($id,$enabled==='1');
    }
    redirect('/users?updated=1');
}
