<?php

namespace Modules\UniOpsDocumentManagement\Services;

class DocumentPermissionContributor
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public function uniOpsPermissions(): array
    {
        return [
            'documents.view' => [
                'name' => 'View Documents',
                'description' => 'View institutional documents and digital locker files',
                'category' => 'Document Management',
            ],
            'documents.upload' => [
                'name' => 'Upload Documents',
                'description' => 'Upload new documents and certificates',
                'category' => 'Document Management',
            ],
            'documents.update' => [
                'name' => 'Update Documents',
                'description' => 'Update document metadata and properties',
                'category' => 'Document Management',
            ],
            'documents.delete' => [
                'name' => 'Delete Documents',
                'description' => 'Soft delete or archive documents',
                'category' => 'Document Management',
            ],
            'documents.download' => [
                'name' => 'Download Documents',
                'description' => 'Download binary files and certificate copies',
                'category' => 'Document Management',
            ],
            'documents.versions.view' => [
                'name' => 'View Version History',
                'description' => 'Inspect historical versions of documents',
                'category' => 'Document Management',
            ],
            'documents.versions.create' => [
                'name' => 'Create Document Versions',
                'description' => 'Upload replacement versions for existing documents',
                'category' => 'Document Management',
            ],
            'documents.verify' => [
                'name' => 'Verify Documents',
                'description' => 'Approve and verify submitted documents and marks cards',
                'category' => 'Document Management',
            ],
            'documents.reject' => [
                'name' => 'Reject Documents',
                'description' => 'Reject submitted documents with reason',
                'category' => 'Document Management',
            ],
            'documents.share' => [
                'name' => 'Share Documents',
                'description' => 'Generate time-limited public or password-protected links',
                'category' => 'Document Management',
            ],
            'documents.types.view' => [
                'name' => 'View Document Types',
                'description' => 'Inspect registered document type schemas',
                'category' => 'Document Management',
            ],
            'documents.types.manage' => [
                'name' => 'Manage Document Types',
                'description' => 'Register and configure document types and retention rules',
                'category' => 'Document Management',
            ],
            'documents.audit.view' => [
                'name' => 'View Document Audit Trail',
                'description' => 'Inspect security access and lifecycle logs of documents',
                'category' => 'Document Management',
            ],
            'documents.folders.manage' => [
                'name' => 'Manage Folders',
                'description' => 'Create, rename, and organise folder structures',
                'category' => 'Document Management',
            ],
        ];
    }
}
