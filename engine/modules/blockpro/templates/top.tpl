<div data-bp-items>
{foreach $list as $item}
  <article data-bp-item="{$item.id}">
    <a href="{$item.url}">{$item.title}</a>
    <span>Рейтинг {$item.rating} · Просмотры {$item.views|number}</span>
  </article>
{foreachelse}
  <p>Нет доступных новостей</p>
{/foreach}
</div>
{include 'pagination.tpl'}
