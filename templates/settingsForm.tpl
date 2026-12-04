{**
 * plugins/generic/recaptchaV3/templates/settingsForm.tpl
 *
 * Copyright (c) 2014-2025 Simon Fraser University
 * Copyright (c) 2003-2025 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * reCAPTCHA v3 plugin settings (site administrators only)
 *}
<script src="{$keyCheckScriptUrl|escape}"></script>
<script>
	$(function() {ldelim}
		var form = document.getElementById('recaptchaV3SettingsForm');
		// Must be attached before the form handler, so the keys are checked before the form is sent.
		pkpRecaptchaV3KeyCheck.attach(form, {$keyCheckConfig}, window);
		$(form).pkpHandler('$.pkp.controllers.form.AjaxFormHandler');
	{rdelim});
</script>

<form class="pkp_form" id="recaptchaV3SettingsForm" method="post" action="{url router=PKP\core\PKPApplication::ROUTE_COMPONENT op="manage" category="generic" plugin=$pluginName verb="settings" save=true}">
	{csrf}
	<input type="hidden" name="keyCheckToken" value="">
	<input type="hidden" name="keyCheckError" value="">
	{include file="common/formErrors.tpl"}
	{include file="controllers/notification/inPlaceNotification.tpl" notificationId="recaptchaV3SettingsFormNotification"}

	<div class="pkp_notification" id="recaptchaV3CoreRequirement">
		{include file="controllers/notification/inPlaceNotificationContent.tpl" notificationId="recaptchaV3CoreRequirementContent" notificationStyleClass="notifyInfo" notificationContents={translate key="plugins.generic.recaptchaV3.settings.coreCaptchaRequirement"}}
	</div>

	{foreach from=$coreCaptchaWarnings item=coreCaptchaWarning name=coreCaptchaWarnings}
		<div class="pkp_notification" id="recaptchaV3CoreWarning{$smarty.foreach.coreCaptchaWarnings.iteration}">
			{include file="controllers/notification/inPlaceNotificationContent.tpl" notificationId="recaptchaV3CoreWarningContent{$smarty.foreach.coreCaptchaWarnings.iteration}" notificationStyleClass="notifyWarning" notificationContents=$coreCaptchaWarning|escape}
		</div>
	{/foreach}

	<div id="description">{translate key="plugins.generic.recaptchaV3.settings.description"}</div>
	<p id="recaptchaV3KeyCheckDescription">{translate key="plugins.generic.recaptchaV3.settings.keyCheck.description"}</p>

	{fbvFormArea id="recaptchaV3SettingsFormArea"}
		{fbvFormSection title="plugins.generic.recaptchaV3.settings.siteKey" required=true}
			{fbvElement type="text" id="siteKey" value=$siteKey required=true}
		{/fbvFormSection}

		{if $secretKeySaved}
			{assign var="secretKeyDescription" value="plugins.generic.recaptchaV3.settings.secretKey.saved"}
		{else}
			{assign var="secretKeyDescription" value=""}
		{/if}
		{fbvFormSection title="plugins.generic.recaptchaV3.settings.secretKey" description=$secretKeyDescription required=!$secretKeySaved}
			{fbvElement type="text" password=true id="secretKey" value="" required=!$secretKeySaved}
		{/fbvFormSection}

		{fbvFormSection title="plugins.generic.recaptchaV3.settings.scoreThreshold" description="plugins.generic.recaptchaV3.settings.scoreThreshold.description" required=true}
			{fbvElement type="text" id="scoreThreshold" value=$scoreThreshold size=$fbvStyles.size.SMALL required=true}
		{/fbvFormSection}

		{fbvFormSection title="plugins.generic.recaptchaV3.settings.forms" list=true}
			{fbvElement type="checkbox" id="captchaOnLogin" value="1" checked=$captchaOnLogin label="plugins.generic.recaptchaV3.settings.captchaOnLogin"}
			{fbvElement type="checkbox" id="captchaOnRegister" value="1" checked=$captchaOnRegister label="plugins.generic.recaptchaV3.settings.captchaOnRegister"}
			{fbvElement type="checkbox" id="captchaOnLostPassword" value="1" checked=$captchaOnLostPassword label="plugins.generic.recaptchaV3.settings.captchaOnLostPassword"}
		{/fbvFormSection}

		{fbvFormSection list=true}
			{fbvElement type="checkbox" id="enforceHostname" value="1" checked=$enforceHostname label="plugins.generic.recaptchaV3.settings.enforceHostname"}
		{/fbvFormSection}
	{/fbvFormArea}

	{fbvFormButtons submitDisabled=!empty($coreCaptchaWarnings)}

	<p><span class="formRequired">{translate key="common.requiredField"}</span></p>
</form>
