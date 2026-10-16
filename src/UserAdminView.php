<?php
declare(strict_types=1);
if(!administrator()): http_response_code(403); ?>
<h1>Access denied</h1><p class="notice">Only administrators can manage users.</p>
<?php else:
$search=is_string($_GET['q']??null)?substr(trim($_GET['q']),0,190):'';
$page=max(1,min(100000,(int)($_GET['page']??1)));
$where=$search!==''?' WHERE login LIKE ? OR email LIKE ?':'';
$params=$search!==''?['%'.$search.'%','%'.$search.'%']:[];
$total=(int)query('SELECT COUNT(*) FROM users'.$where,$params)->fetchColumn();
$rows=query('SELECT id,login,email FROM users'.$where.' ORDER BY login,id LIMIT 50 OFFSET '.(($page-1)*50),$params)->fetchAll();
$roleMap=[];
if($rows){
    $ids=array_column($rows,'id');
    foreach(query('SELECT ur.user_id,r.name FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id IN ('.implode(',',array_fill(0,count($ids),'?')).') ORDER BY r.name',$ids)->fetchAll() as $role) $roleMap[$role['user_id']][]=$role['name'];
}
$deleteId=is_string($_GET['delete']??null)?$_GET['delete']:'';
$deleting=validId($deleteId)?query('SELECT id,login FROM users WHERE id=?',[$deleteId])->fetch():false;
?>
<h1>Users &amp; permissions</h1>
<p class="muted">Administrators can manage accounts. Maintainers can moderate content but cannot manage users.</p>
<?php if(isset($_GET['updated'])): ?><p class="notice">The user account has been updated.</p><?php endif; ?>
<?php if($deleting && $deleting['id']!==$currentUser['id']): ?>
<form method="post" class="card form-narrow"><?=csrfField()?><input type="hidden" name="action" value="user-delete"><input type="hidden" name="user_id" value="<?=e($deleting['id'])?>">
<h2>Delete <?=e($deleting['login'])?>?</h2><p>The account and sign-in access will be removed. Suggestions, logos and messages remain without their account link. This action cannot be undone.</p>
<label>Type the exact username to confirm<input name="confirm_login" required maxlength="190" autocomplete="off"></label>
<div class="actions"><button class="danger">Delete user permanently</button><a href="/users">Cancel</a></div></form>
<?php endif; ?>
<form method="get" class="card filters"><label>Username or email<input name="q" maxlength="190" value="<?=e($search)?>"></label><button>Search</button></form>
<p class="muted"><?=number_format($total,0,'.',',')?> users</p>
<div class="card table-wrap"><table><thead><tr><th>Username</th><th>Email</th><th>Roles</th><th>Administration</th></tr></thead><tbody>
<?php foreach($rows as $row): $roles=$roleMap[$row['id']]??[]; $admin=in_array('Administrator',$roles,true); ?>
<tr><td><?=e($row['login'])?></td><td><?=e($row['email'])?></td><td><?=e($roles?implode(', ',array_unique($roles)):'User')?></td><td>
<?php if($row['id']===$currentUser['id']): ?><span class="muted">Your account — managed by another administrator</span>
<?php else: ?><form method="post" class="actions"><?=csrfField()?><input type="hidden" name="action" value="user-role"><input type="hidden" name="user_id" value="<?=e($row['id'])?>"><input type="hidden" name="enabled" value="<?=$admin?'0':'1'?>"><button class="secondary"><?=$admin?'Remove administrator':'Make administrator'?></button><a href="/users?delete=<?=e($row['id'])?>">Delete user…</a></form><?php endif; ?>
</td></tr><?php endforeach; ?>
<?php if(!$rows): ?><tr><td colspan="4">No matching users.</td></tr><?php endif; ?></tbody></table></div>
<div class="pagination"><?php if($page>1): ?><a href="/users?<?=e(http_build_query(['q'=>$search,'page'=>$page-1]))?>">← Previous</a><?php endif; ?><?php if($page*50<$total): ?><a href="/users?<?=e(http_build_query(['q'=>$search,'page'=>$page+1]))?>">Next →</a><?php endif; ?></div>
<?php endif; ?>
