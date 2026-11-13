{strip}
<div class="form-group">
	{formlabel label="Protection Level"}
	{forminput}
		{if $gBitSystem->isFeatureActive( 'protector_single_role' )}
			Assign content to the following user role:<br/>
			{html_options name="protector[role_id]" options=$protectorRolesId selected=$serviceHash.protector.role_id}
			{formhelp note="Users assigned to this role can view this content item."}
		{else}
			Limit access to the following user roles:<br/>
			{foreach from=$protectorRoles key=roleId item=role}
				<input type="checkbox" name="protector[role_id][]" value="{$roleId}" {if isset($serviceHash.protector.role.$roleId)}checked="checked"{/if} /> {$role.role_name}<br/>
			{/foreach}
			{formhelp note="Users assigned to these roles can view this content item."}
		{/if}
		{if $protectorInsideCount}
			<br/><label><input type="checkbox" name="protector[apply_inside]" value="1"{if !$smarty.request.protector || $smarty.request.protector.apply_inside} checked="checked"{/if} /> {tr}If the access above changes, apply it to everything inside{/tr} ({$protectorInsideCount} {tr}items{/tr})</label>
			{formhelp note="Access is kept per item, so without this only this item's own page changes. Clear it to leave what is inside as it is."}
		{/if}
	{/forminput}
</div>
{/strip}