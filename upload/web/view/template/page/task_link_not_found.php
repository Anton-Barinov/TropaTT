<?php declare(strict_types=1); ?>
<?php $title = $t('task_link_not_found.title', 'Задача не найдена — TropaTT'); ?>
<body data-page="task-link-not-found">
<div class="container py-5">
  <section class="crm-card">
    <div class="card-body">
      <h1 class="h3" data-i18n="task_link_not_found.heading"><?= htmlspecialchars($t('task_link_not_found.heading', 'Задача не найдена'), ENT_QUOTES, 'UTF-8') ?></h1>
      <p class="mb-3">
        <?= str_replace(
            '{key}',
            '<code>' . htmlspecialchars((string)($task_lookup ?? ''), ENT_QUOTES, 'UTF-8') . '</code>',
            htmlspecialchars($t('task_link_not_found.message', 'По ключу {key} задача не найдена или у вас нет к ней доступа.'), ENT_QUOTES, 'UTF-8')
        ) ?>
      </p>
      <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-sm crm-btn-primary" href="index.php?route=tasks&search=<?= rawurlencode((string)($task_lookup ?? '')) ?>" data-i18n="task_link_not_found.search_link"><?= htmlspecialchars($t('task_link_not_found.search_link', 'Найти в задачах'), ENT_QUOTES, 'UTF-8') ?></a>
        <a class="btn btn-sm crm-btn-secondary" href="index.php?route=tasks" data-i18n="task_link_not_found.back_link"><?= htmlspecialchars($t('task_link_not_found.back_link', 'К списку задач'), ENT_QUOTES, 'UTF-8') ?></a>
      </div>
    </div>
  </section>
</div>
