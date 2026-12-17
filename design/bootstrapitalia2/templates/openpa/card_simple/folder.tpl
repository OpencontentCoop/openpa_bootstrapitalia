{def $link = $openpa.content_link.full_link}
{if $node.object.remote_id|eq('OpenPaRuoli')}
    {set $link = '/openpa/roles'|ezurl(no)}
{/if}
<div class="cmp-card-simple card-wrapper h-100 pb-0 rounded bg-white border border-light {$node|access_style}">
    <div class="card shadow-sm rounded">
        <div class="card-body">
            <a href="{$link}" data-element="{$openpa.data_element.value|wash()}" class="d-block text-decoration-none">
                <h3 class="card-title title-xlarge">
                    {$node.name|wash()}
                    {include uri='design:parts/card_title_suffix.tpl'}
                    {if and($openpa.content_link.is_node_link|not(), $node.can_edit)}
                        <a href="{$node.url_alias|ezurl(no)}">
                            <span class="fa-stack">
                              <i aria-hidden="true" class="fa fa-circle fa-stack-2x"></i>
                              <i aria-hidden="true" class="fa fa-wrench fa-stack-1x fa-inverse"></i>
                            </span>
                        </a>
                    {/if}
                </h3>
            </a>
            {include uri='design:openpa/card/parts/abstract.tpl' wrapper_class="titillium text-paragraph mb-0"}
        </div>
    </div>
</div>
