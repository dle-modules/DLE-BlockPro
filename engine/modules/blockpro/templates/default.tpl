<div data-bp-items>
{foreach $list as $item}
  <article data-bp-item="{$item.id}">
    <a href="{$item.url}">{$item.title}</a>
    <p>{$item.story|excerpt:180}</p>
  </article>
{foreachelse}
  <p>Нет доступных новостей</p>
{/foreach}
</div>
{include 'pagination.tpl'}
