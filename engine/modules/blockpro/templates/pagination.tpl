{if $pagination.enabled}
<nav data-bp-nav aria-label="Страницы блока">
  {if $pagination.prev}<a href="{$pagination.prev.url}" data-bp-page="{$pagination.prev.page}">Назад</a>{/if}
  {foreach $pagination.links as $link}
    {if $link.type == 'gap'}…
    {elseif $link.current}<span aria-current="page">{$link.page}</span>
    {else}<a href="{$link.url}" data-bp-page="{$link.page}">{$link.page}</a>{/if}
  {/foreach}
  {if $pagination.next}
    <a data-bp-next href="{$pagination.next.url}" data-bp-page="{$pagination.next.page}">{if $pagination.mode == 'more' || $pagination.mode == 'infinite'}Показать ещё{else}Далее{/if}</a>
  {/if}
  {if $pagination.truncated}Доступны первые 100 страниц{/if}
</nav>
{/if}
