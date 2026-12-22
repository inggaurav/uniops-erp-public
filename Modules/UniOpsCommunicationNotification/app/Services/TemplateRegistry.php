<?php

namespace Modules\UniOpsCommunicationNotification\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\UniOpsCommunicationNotification\Exceptions\CommunicationSecurityException;
use Modules\UniOpsCommunicationNotification\Exceptions\TemplateNotFoundException;
use Modules\UniOpsCommunicationNotification\Models\CommTemplate;
use Modules\UniOpsCommunicationNotification\Models\CommTemplateRegistration;
use Modules\UniOpsCommunicationNotification\Models\CommTemplateVersion;
use Modules\UniOpsCommunicationNotification\ValueObjects\RenderedMessage;

class TemplateRegistry
{
    public function __construct(
        protected PlaceholderResolver $resolver
    ) {}

    /**
     * Register a batch of templates from a module.
     *
     * @param  array<string, array<string, mixed>>  $templates
     *
     * @throws CommunicationSecurityException
     */
    public function register(string $module, array $templates): void
    {
        // Early boot / migration safety
        if (! Schema::hasTable('comm_templates') || ! Schema::hasTable('comm_template_registrations')) {
            return;
        }

        DB::transaction(function () use ($module, $templates) {
            foreach ($templates as $key => $config) {
                $existingReg = CommTemplateRegistration::where('template_key', $key)->first();

                if ($existingReg && $existingReg->module_alias !== $module) {
                    throw new CommunicationSecurityException(
                        "Template key [{$key}] is already registered by module [{$existingReg->module_alias}]. Module [{$module}] cannot hijack it."
                    );
                }

                if (! $existingReg) {
                    CommTemplateRegistration::create([
                        'template_key' => $key,
                        'module_alias' => $module,
                        'registered_at' => now(),
                        'metadata' => ['initial_version' => $config['version'] ?? 1],
                    ]);
                }

                $template = CommTemplate::firstOrNew(['key' => $key]);
                $template->name = $config['name'] ?? $key;
                $template->description = $config['description'] ?? null;
                $template->owning_module = $module;
                $template->is_critical = (bool) ($config['is_critical'] ?? false);
                $template->is_active = (bool) ($config['is_active'] ?? true);
                $template->merge_field_schema = $config['merge_field_schema'] ?? [];
                $template->metadata = $config['metadata'] ?? [];
                $template->organization_id = $config['organization_id'] ?? null;
                $template->workspace_id = $config['workspace_id'] ?? null;
                $template->save();

                if (! empty($config['channels']) && is_array($config['channels'])) {
                    foreach ($config['channels'] as $channel => $channelConfig) {
                        $versionNum = (int) ($channelConfig['version'] ?? 1);
                        $locale = $channelConfig['locale'] ?? 'en';

                        CommTemplateVersion::updateOrCreate(
                            [
                                'template_id' => $template->id,
                                'version' => $versionNum,
                                'channel' => $channel,
                                'locale' => $locale,
                            ],
                            [
                                'subject' => $channelConfig['subject'] ?? null,
                                'body' => $channelConfig['body'] ?? '',
                                'action_url' => $channelConfig['action_url'] ?? null,
                                'metadata' => $channelConfig['metadata'] ?? [],
                            ]
                        );
                    }
                }
            }
        });
    }

    public function getTemplate(string $key): CommTemplate
    {
        $template = CommTemplate::where('key', $key)->where('is_active', true)->first();

        if (! $template) {
            throw new TemplateNotFoundException("Communication template [{$key}] not found or inactive.");
        }

        return $template;
    }

    public function resolveVersion(
        CommTemplate $template,
        string $channel,
        ?int $version = null,
        string $locale = 'en'
    ): CommTemplateVersion {
        $templateVersion = $version !== null
            ? $template->getVersion($version, $channel, $locale)
            : $template->getLatestVersion($channel, $locale);

        if (! $templateVersion) {
            throw new TemplateNotFoundException(
                "No template version found for key [{$template->key}], channel [{$channel}], locale [{$locale}]."
            );
        }

        return $templateVersion;
    }

    public function render(
        CommTemplate $template,
        CommTemplateVersion $version,
        array $mergeData
    ): RenderedMessage {
        // Validate schema
        $this->resolver->validateSchema($template->merge_field_schema, $mergeData);

        $subject = $version->subject !== null
            ? $this->resolver->resolve($version->subject, $mergeData)
            : null;

        $body = $this->resolver->resolve($version->body, $mergeData);

        $actionUrl = $version->action_url !== null
            ? $this->resolver->resolve($version->action_url, $mergeData)
            : null;

        return new RenderedMessage(
            subject: $subject,
            body: $body,
            actionUrl: $actionUrl,
            metadata: $version->metadata ?? []
        );
    }
}
