<?php

namespace Modules\UniOpsCommunicationNotification\Contracts;

interface RegistersCommunicationTemplates
{
    /**
     * @return array<string, array{
     *     name: string,
     *     description?: string,
     *     is_critical?: bool,
     *     merge_field_schema?: array<string, string>,
     *     channels: array<string, array{
     *         subject?: string,
     *         body: string,
     *         action_url?: string,
     *         locale?: string,
     *         version?: int
     *     }>
     * }>
     */
    public function communicationTemplates(): array;
}
