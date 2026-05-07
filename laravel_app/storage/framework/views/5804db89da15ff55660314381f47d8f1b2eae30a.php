<?php
    $fileFields   = $moduleConfig['file_fields'] ?? [];
    $fieldLabels  = $moduleConfig['field_labels'] ?? [];
    $fieldOptions = $moduleConfig['field_options'] ?? [];
    $fieldLookups = $fieldLookups ?? [];
    $activeRouteKey = ($routeKey ?? $moduleKey);
    $editAction = null;
    if ($mode === 'edit') {
        $editAction = route($activeRouteKey . '.update', ['record' => $recordId]);
        if ($activeRouteKey === 'phancong') {
            $editAction = route('phancong.save', ['record' => $recordId]);
        } elseif ($activeRouteKey === 'hopdong') {
            $editAction = route('hopdong.save', ['record' => $recordId]);
        }
    }
?>
<section class="panel">
    <?php if($errors->any()): ?>
        <div class="auth-alert auth-alert-error" style="margin-bottom:12px">
            <?php $__currentLoopData = $errors->all(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $err): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><div><?php echo e($err); ?></div><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
    <?php endif; ?>
    <form method="post" action="<?php echo e($mode === 'create' ? route($activeRouteKey . '.store') : $editAction); ?>" <?php echo e(count($fileFields) ? 'enctype="multipart/form-data"' : ''); ?>>
        <?php echo csrf_field(); ?>
        <?php if($mode === 'edit' && $activeRouteKey !== 'phancong' && $activeRouteKey !== 'hopdong'): ?>
            <?php echo method_field('PUT'); ?>
        <?php endif; ?>

        <?php $primaryKeys = is_array($resourceConfig['primary_key']) ? $resourceConfig['primary_key'] : [$resourceConfig['primary_key']] ?>
        <div class="field-grid">
            <?php $__currentLoopData = $resourceConfig['columns']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $column): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <?php
                    $field           = $column['field'];
                    $isPrimaryKey    = in_array($field, $primaryKeys, true);
                    $isAutoIncrement = str_contains($column['extra'], 'auto_increment');
                    $shouldDisable   = ($mode === 'edit' && $isPrimaryKey) || $isAutoIncrement;
                    $value           = old($field, data_get($record, $field, $column['default']));
                    $label           = $fieldLabels[$field] ?? $field;
                    $isTextarea      = str_contains($column['type'], 'text');
                    $isEnum          = str_starts_with($column['type'], 'enum(');
                    $inputType       = 'text';
                    if (str_contains($column['type'], 'date') && !str_contains($column['type'], 'datetime')) {
                        $inputType = 'date';
                    } elseif (str_contains($column['type'], 'time')) {
                        $inputType = 'time';
                    } elseif (str_contains($column['type'], 'int') || str_contains($column['type'], 'decimal') || str_contains($column['type'], 'float') || str_contains($column['type'], 'double')) {
                        $inputType = 'number';
                    }
                    // Parse enum values from type string e.g. enum('A','B')
                    $enumValues = [];
                    if ($isEnum) {
                        preg_match_all("/'([^']+)'/", $column['type'], $em);
                        $enumValues = $em[1] ?? [];
                    }
                    // Config-defined options override enum parsing
                    if (!empty($fieldOptions[$field])) {
                        $isEnum     = true;
                        $enumValues = $fieldOptions[$field];
                    }
                    // Dynamic DB lookup overrides everything else
                    $lookupOptions = $fieldLookups[$field] ?? null;
                ?>
                <div class="<?php echo e($isTextarea ? 'full-span' : ''); ?>">
                    <label for="<?php echo e($field); ?>"><?php echo e($label); ?></label>
                    <?php if(in_array($field, $fileFields, true)): ?>
                        <?php if($value): ?>
                            <div class="top-gap-sm" style="margin-bottom:6px">
                                <img src="<?php echo e(route('legacy.upload', ['path' => 'photos/' . $value])); ?>" alt="Ảnh hiện tại" style="max-height:80px;border-radius:4px;border:1px solid #e5e7eb;">
                            </div>
                        <?php endif; ?>
                        <input id="<?php echo e($field); ?>" name="<?php echo e($field); ?>" type="file" accept="image/*" <?php echo e($shouldDisable ? 'disabled' : ''); ?>>
                    <?php elseif($field === 'MaBac'): ?>
                        
                        <?php
                            // Use provided groupedSalaryGrades or fetch if not available
                            if (!isset($groupedSalaryGrades) || empty($groupedSalaryGrades)) {
                                $conn = config('service_registry.services.payroll.connection', 'payroll');
                                $allSalaryGrades = DB::connection($conn)
                                    ->table('bacluong as b')
                                    ->leftJoin('ngachluong as n', 'b.MaNgach', '=', 'n.MaNgach')
                                    ->select('b.MaBac', 'b.TenBac', 'b.HeSoLuong', 'b.LuongCoSo', 'n.TenNgach')
                                    ->orderBy('n.TenNgach')
                                    ->orderBy('b.HeSoLuong')
                                    ->get();
                                $groupedSalaryGrades = $allSalaryGrades->groupBy('TenNgach');
                            }
                        ?>
                        <?php if(!empty($groupedSalaryGrades)): ?>
                            <select id="<?php echo e($field); ?>" name="<?php echo e($field); ?>" <?php echo e($shouldDisable ? 'disabled' : ''); ?> <?php echo e(!$column['nullable'] && !$shouldDisable ? 'required' : ''); ?>>
                                <option value="">-- Chọn --</option>
                                <?php $__currentLoopData = $groupedSalaryGrades; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $ngach => $grades): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <optgroup label="<?php echo e($ngach ?: 'Khác'); ?>">
                                        <?php $__currentLoopData = $grades; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $grade): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                            <?php
                                                $luong = number_format((float)$grade->HeSoLuong * (float)($grade->LuongCoSo ?? 5310000), 0, ',', '.');
                                            ?>
                                            <option value="<?php echo e($grade->MaBac); ?>"
                                                <?php echo e((string)$value === (string)$grade->MaBac ? 'selected' : ''); ?>>
                                                <?php echo e($grade->TenBac); ?> — HS: <?php echo e($grade->HeSoLuong); ?> (<?php echo e($luong); ?> VNĐ)
                                            </option>
                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                    </optgroup>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                        <?php elseif($lookupOptions !== null): ?>
                            
                            <select id="<?php echo e($field); ?>" name="<?php echo e($field); ?>" <?php echo e($shouldDisable ? 'disabled' : ''); ?> <?php echo e(!$column['nullable'] && !$shouldDisable ? 'required' : ''); ?>>
                                <option value="">-- Chọn --</option>
                                <?php $__currentLoopData = $lookupOptions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $opt): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($opt['value']); ?>" <?php echo e((string)$value === (string)$opt['value'] ? 'selected' : ''); ?>><?php echo e($opt['label']); ?></option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                        <?php endif; ?>
                    <?php elseif($lookupOptions !== null): ?>
                        <select id="<?php echo e($field); ?>" name="<?php echo e($field); ?>" <?php echo e($shouldDisable ? 'disabled' : ''); ?> <?php echo e(!$column['nullable'] && !$shouldDisable ? 'required' : ''); ?>>
                            <option value="">-- Chọn --</option>
                            <?php $__currentLoopData = $lookupOptions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $opt): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($opt['value']); ?>" <?php echo e((string)$value === (string)$opt['value'] ? 'selected' : ''); ?>><?php echo e($opt['label']); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    <?php elseif($isEnum): ?>
                        <select id="<?php echo e($field); ?>" name="<?php echo e($field); ?>" <?php echo e($shouldDisable ? 'disabled' : ''); ?> <?php echo e(!$column['nullable'] && !$shouldDisable ? 'required' : ''); ?>>
                            <?php if($column['nullable']): ?>
                                <option value="">-- Chọn --</option>
                            <?php endif; ?>
                            <?php $__currentLoopData = $enumValues; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $opt): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($opt); ?>" <?php echo e($value == $opt ? 'selected' : ''); ?>><?php echo e($opt); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    <?php elseif($isTextarea): ?>
                        <textarea id="<?php echo e($field); ?>" name="<?php echo e($field); ?>" <?php echo e($shouldDisable ? 'disabled' : ''); ?>><?php echo e($value); ?></textarea>
                    <?php else: ?>
                        <input id="<?php echo e($field); ?>" name="<?php echo e($field); ?>" type="<?php echo e($inputType); ?>" value="<?php echo e($value); ?>" <?php echo e($shouldDisable ? 'disabled' : ''); ?> <?php echo e(!$column['nullable'] && !$shouldDisable ? 'required' : ''); ?>>
                    <?php endif; ?>
                    <?php $__errorArgs = [$field];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><span class="field-error"><?php echo e($message); ?></span><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                </div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>

        <div class="form-actions-bar">
            <button class="btn" type="submit"><?php echo e($mode === 'create' ? 'Tạo bản ghi' : 'Cập nhật bản ghi'); ?></button>
            <a class="btn btn-secondary" href="<?php echo e(route($activeRouteKey . '.index')); ?>">Về danh sách</a>
        </div>
    </form>
</section>
<?php /**PATH C:\xampp\htdocs\du_an2\laravel_app\resources\views/resource_modules/partials/form_content.blade.php ENDPATH**/ ?>