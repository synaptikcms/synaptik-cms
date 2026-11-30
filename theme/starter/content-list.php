<?php
$heading = sl_type_label($list_type, true);
?>
<div class="content-list">
    <h1 class="list-heading"><?php echo htmlspecialchars($heading); ?></h1>

    <?php if (empty($articles) && empty($projects) && empty($by_type)): ?>
    <p class="empty-state"><?php echo __t('no_content_yet') ?: 'Nothing here yet.'; ?></p>
    <?php endif; ?>

    <?php if (!empty($articles)): ?>
    <div class="articles-grid">
        <?php foreach ($articles as $article): ?>
            <?php echo render_article_card($article); ?>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if (!empty($projects)): ?>
    <div class="projects-grid">
        <?php foreach ($projects as $project): ?>
            <?php echo render_project_card($project); ?>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php foreach (($by_type ?? []) as $typeSlug => $typeItems): ?>
        <?php if ($typeSlug === 'article' || $typeSlug === 'project') continue; ?>
    <h2><?php echo hsc(sl_type_label($typeSlug, true)); ?></h2>
    <div class="articles-grid">
        <?php foreach ($typeItems as $typeItem): ?>
            <?php echo render_article_card($typeItem); ?>
        <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
</div>
