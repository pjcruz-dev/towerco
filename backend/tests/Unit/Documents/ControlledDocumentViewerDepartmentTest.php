<?php

declare(strict_types=1);

namespace Tests\Unit\Documents;

use App\Modules\Documents\Support\ControlledDocumentViewerDepartment;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ControlledDocumentViewerDepartmentTest extends TestCase
{
    /** @var list<array{code: string, label: string}> */
    private array $catalog = [
        ['code' => 'BDD', 'label' => 'Business Development Department'],
        ['code' => 'EDD', 'label' => 'Engineering & Design Department'],
        ['code' => 'FAD', 'label' => 'Financial Accounting Department'],
        ['code' => 'HRD', 'label' => 'Human Resource Department'],
        ['code' => 'LRC', 'label' => 'Legal and Regulatory Compliance'],
        ['code' => 'OHS', 'label' => 'Occupational Health and Safety Management System'],
        ['code' => 'OMD', 'label' => 'Operation and Maintenance'],
        ['code' => 'PID', 'label' => 'Project Implementation Department'],
        ['code' => 'QMS', 'label' => 'Quality Management System'],
        ['code' => 'SAQ', 'label' => 'Site Acquisition'],
        ['code' => 'SCM', 'label' => 'Supply Chain Management'],
        ['code' => 'TQGO', 'label' => 'Technology and Quality Governance Office'],
    ];

    #[Test]
    public function it_maps_profile_departments_onto_register_departments(): void
    {
        $this->assertContains('Financial Accounting Department', ControlledDocumentViewerDepartment::filterValues('Finance and Accounting', $this->catalog));
        $this->assertContains('Operation and Maintenance', ControlledDocumentViewerDepartment::filterValues('Operations & Maintenance', $this->catalog));
        $this->assertContains('Operation and Maintenance', ControlledDocumentViewerDepartment::filterValues('Operations and Maintenance', $this->catalog));
        $this->assertContains('Project Implementation Department', ControlledDocumentViewerDepartment::filterValues('Project Implementation', $this->catalog));
        $this->assertContains('Engineering & Design Department', ControlledDocumentViewerDepartment::filterValues('Engineering & Design', $this->catalog));
        $this->assertContains('Supply Chain Management', ControlledDocumentViewerDepartment::filterValues('Supply Chain Management', $this->catalog));
        $this->assertContains('Technology and Quality Governance Office', ControlledDocumentViewerDepartment::filterValues('Technology and Quality Governance', $this->catalog));
        $this->assertContains('Business Development Department', ControlledDocumentViewerDepartment::filterValues('Business Development', $this->catalog));
        $this->assertContains('Human Resource Department', ControlledDocumentViewerDepartment::filterValues('Human Resources and Admin', $this->catalog));
        $this->assertContains('Legal and Regulatory Compliance', ControlledDocumentViewerDepartment::filterValues('Legal Regulatory Compliance', $this->catalog));
        $this->assertContains('Site Acquisition', ControlledDocumentViewerDepartment::filterValues('SAQ And Regulatory Compliance', $this->catalog));
        $this->assertContains('Site Acquisition', ControlledDocumentViewerDepartment::filterValues('Site Acquisition and Permitting', $this->catalog));
    }

    #[Test]
    public function it_does_not_guess_an_unrelated_department(): void
    {
        $values = ControlledDocumentViewerDepartment::filterValues('Executive Office', $this->catalog);
        $this->assertSame(['Executive Office'], $values);

        $safety = ControlledDocumentViewerDepartment::filterValues('Government Relations Office & Health Safety', $this->catalog);
        $this->assertNotContains('Occupational Health and Safety Management System', $safety);
    }
}
