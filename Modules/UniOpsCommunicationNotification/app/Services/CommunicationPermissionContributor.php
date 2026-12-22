<?php

namespace Modules\UniOpsCommunicationNotification\Services;

class CommunicationPermissionContributor
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public function uniOpsPermissions(): array
    {
        return [
            'communications.view' => [
                'name' => 'View Communications',
                'description' => 'View communication dispatches and notification activity',
                'category' => 'Communications',
            ],
            'communications.send' => [
                'name' => 'Send Communications',
                'description' => 'Send institutional notifications and broadcast messages',
                'category' => 'Communications',
            ],
            'communications.templates.view' => [
                'name' => 'View Communication Templates',
                'description' => 'View notification templates and versions',
                'category' => 'Communications',
            ],
            'communications.templates.create' => [
                'name' => 'Create Communication Templates',
                'description' => 'Create new notification templates',
                'category' => 'Communications',
            ],
            'communications.templates.update' => [
                'name' => 'Update Communication Templates',
                'description' => 'Edit or version notification templates',
                'category' => 'Communications',
            ],
            'communications.deliveries.view' => [
                'name' => 'View Delivery Logs',
                'description' => 'Inspect channel deliveries and attempt logs',
                'category' => 'Communications',
            ],
            'communications.deliveries.retry' => [
                'name' => 'Retry Deliveries',
                'description' => 'Trigger manual retries for failed communication deliveries',
                'category' => 'Communications',
            ],
            'communications.preferences.view' => [
                'name' => 'View Notification Preferences',
                'description' => 'View recipient notification channel preferences',
                'category' => 'Communications',
            ],
            'communications.preferences.manage' => [
                'name' => 'Manage Notification Preferences',
                'description' => 'Update recipient notification channel preferences',
                'category' => 'Communications',
            ],
            'communications.providers.view' => [
                'name' => 'View Provider Status',
                'description' => 'View configured communication providers (excluding credentials)',
                'category' => 'Communications',
            ],
        ];
    }
}
