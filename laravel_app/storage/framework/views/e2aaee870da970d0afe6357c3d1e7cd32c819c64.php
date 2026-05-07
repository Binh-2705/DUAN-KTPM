<?php if($paginator->hasPages()): ?>
    <nav role="navigation" aria-label="Pagination Navigation" style="display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;margin-top:16px;">
        <div style="color:#475569;font-size:14px;">
            Hien thi <?php echo e($paginator->firstItem() ?? 0); ?> den <?php echo e($paginator->lastItem() ?? 0); ?> trong tong <?php echo e($paginator->total()); ?> ket qua
        </div>

        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <?php if($paginator->onFirstPage()): ?>
                <span style="padding:8px 12px;border:1px solid #cbd5e1;border-radius:999px;color:#94a3b8;background:#f8fafc;">Trang truoc</span>
            <?php else: ?>
                <a href="<?php echo e($paginator->previousPageUrl()); ?>" rel="prev" style="padding:8px 12px;border:1px solid #cbd5e1;border-radius:999px;color:#0f172a;background:#fff;text-decoration:none;">Trang truoc</a>
            <?php endif; ?>

            <?php $__currentLoopData = $elements; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $element): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <?php if(is_string($element)): ?>
                    <span style="padding:8px 4px;color:#64748b;"><?php echo e($element); ?></span>
                <?php endif; ?>

                <?php if(is_array($element)): ?>
                    <?php $__currentLoopData = $element; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $page => $url): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <?php if($page == $paginator->currentPage()): ?>
                            <span aria-current="page" style="min-width:40px;padding:8px 12px;border:1px solid #2563eb;border-radius:999px;background:#2563eb;color:#fff;text-align:center;"><?php echo e($page); ?></span>
                        <?php else: ?>
                            <a href="<?php echo e($url); ?>" style="min-width:40px;padding:8px 12px;border:1px solid #cbd5e1;border-radius:999px;color:#0f172a;background:#fff;text-decoration:none;text-align:center;"><?php echo e($page); ?></a>
                        <?php endif; ?>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                <?php endif; ?>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>

            <?php if($paginator->hasMorePages()): ?>
                <a href="<?php echo e($paginator->nextPageUrl()); ?>" rel="next" style="padding:8px 12px;border:1px solid #cbd5e1;border-radius:999px;color:#0f172a;background:#fff;text-decoration:none;">Trang sau</a>
            <?php else: ?>
                <span style="padding:8px 12px;border:1px solid #cbd5e1;border-radius:999px;color:#94a3b8;background:#f8fafc;">Trang sau</span>
            <?php endif; ?>
        </div>
    </nav>
<?php endif; ?>
<?php /**PATH C:\xampp\htdocs\du_an2\laravel_app\resources\views/vendor/pagination/default.blade.php ENDPATH**/ ?>