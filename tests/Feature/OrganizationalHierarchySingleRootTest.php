<?php

namespace Tests\Feature;

use App\Models\OrganizationalUnit;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class OrganizationalHierarchySingleRootTest extends TestCase
{
    use DatabaseTransactions;

    public function test_database_has_single_root_and_blocks_creating_second_university_root(): void
    {
        $this->assertSame(1, OrganizationalUnit::whereNull('parent_unit_id')->count());

        $admin = $this->createScopedUser('system', 'SUPER_ADMIN');
        $this->actingAsAppUser($admin);

        $this->post(route('master_data.units.store'), [
            'unit_name_ar' => 'جامعة أخرى مكررة',
            'unit_code' => 'UNIV_DUP_'.Str::upper(Str::random(4)),
            'unit_type' => 'university',
            'parent_unit_id' => null,
        ])->assertSessionHasErrors('parent_unit_id');

        $this->assertSame(1, OrganizationalUnit::whereNull('parent_unit_id')->count());
    }

    public function test_dynamic_hierarchy_depth_and_full_path_work_across_arbitrary_levels(): void
    {
        $root = OrganizationalUnit::rootUnit();
        $this->assertNotNull($root);
        $this->assertSame(1, $root->depth());

        $presidency = OrganizationalUnit::create([
            'unit_code' => 'PRES_'.Str::upper(Str::random(4)),
            'unit_name_ar' => 'رئاسة الجامعة',
            'unit_type' => 'administration',
            'is_active' => true,
        ]);

        // تلقائياً يُربط بالجذر الوحيد ويكون عمقه 2
        $this->assertSame($root->organizational_unit_id, $presidency->parent_unit_id);
        $this->assertSame(2, $presidency->depth());
        $this->assertSame($root->unit_name_ar.' / رئاسة الجامعة', $presidency->hierarchyPath());

        $college = OrganizationalUnit::create([
            'parent_unit_id' => $root->organizational_unit_id,
            'unit_code' => 'SCI_'.Str::upper(Str::random(4)),
            'unit_name_ar' => 'كلية العلوم',
            'unit_type' => 'faculty',
            'is_active' => true,
        ]);

        $dept = OrganizationalUnit::create([
            'parent_unit_id' => $college->organizational_unit_id,
            'unit_code' => 'CS_'.Str::upper(Str::random(4)),
            'unit_name_ar' => 'قسم علوم الحاسوب',
            'unit_type' => 'department',
            'is_active' => true,
        ]);

        $branch = OrganizationalUnit::create([
            'parent_unit_id' => $dept->organizational_unit_id,
            'unit_code' => 'AI_'.Str::upper(Str::random(4)),
            'unit_name_ar' => 'شعبة الذكاء الاصطناعي',
            'unit_type' => 'other',
            'is_active' => true,
        ]);

        $this->assertSame(4, $branch->depth());
        $this->assertSame(
            $root->unit_name_ar.' / كلية العلوم / قسم علوم الحاسوب / شعبة الذكاء الاصطناعي',
            $branch->hierarchyPath()
        );

        $tree = collect(OrganizationalUnit::recursiveHierarchy());
        $branchRow = $tree->firstWhere('organizational_unit_id', $branch->organizational_unit_id);
        $this->assertNotNull($branchRow);
        $this->assertSame(4, (int) $branchRow->depth);
        $this->assertSame($branch->hierarchyPath(), $branchRow->full_path);

        $admin = $this->createScopedUser('system', 'SUPER_ADMIN');
        $this->actingAsAppUser($admin);

        $this->get(route('employees.create'))
            ->assertStatus(200)
            ->assertSee($branch->organizational_unit_id, false)
            ->assertSee('شعبة الذكاء الاصطناعي');

        $this->get(route('master_data.index', ['tab' => 'org_units']))
            ->assertStatus(200)
            ->assertSee('شعبة الذكاء الاصطناعي');

        $this->get(route('archive.index'))
            ->assertStatus(200)
            ->assertSee('شعبة الذكاء الاصطناعي');
    }
}
