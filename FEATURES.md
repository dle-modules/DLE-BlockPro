# Примеры BlockPro 7

Топ за неделю в категориях 2 и 5 с подкатегориями

    {include file="engine/modules/blockpro.php?template=top&categories=2,5&subCategories=1&days=7&ttl=300"}

Новости за январь с постером и ценой до 1500

    {include file="engine/modules/blockpro.php?from=01-01-2026&to=31-01-2026&where[]=xf:poster:exist&where[]=xf:price:lt:1500&sort=xfnum:price&order=asc"}

Ручной список с постраничным выводом

    {include file="engine/modules/blockpro.php?template=simple&limit=2&ids=42,7,10-12&sort=ids&nav=pages"}

Без полного текста, автор Иван или Анна

    {include file="engine/modules/blockpro.php?where[]=!fullStory:exist&any[]=author:eq:Иван&any[]=author:eq:Анна"}

Ещё новости текущей категории

    {include file="engine/modules/blockpro.php?categories=this&sort=date&nav=more"}

Похожие на открытую новость

    {include file="engine/modules/blockpro.php?related=this&limit=4"}

Для произвольного текста используйте генератор. В шаблоне между параметрами нужен обычный знак &. Имена дополнительных полей должны существовать на сайте и быть доступны посетителю.
