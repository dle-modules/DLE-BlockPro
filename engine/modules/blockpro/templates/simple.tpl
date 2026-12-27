<div data-bp-items>
{foreach $list as $item}
  <article data-bp-item="{$item.id}">
    <a href="{$item.url}">#{$item.id} {$item.title}</a>
    
  </article>
{foreachelse}
  <p>Нет доступных новостей</p>
{/foreach}
</div>
{include 'pagination.tpl'}
