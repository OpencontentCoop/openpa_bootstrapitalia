<div class="cmp-card-simple card-wrapper h-100 pb-0 rounded bg-white border border-light {$node|access_style}">
    <div class="card shadow-sm rounded">
        <div class="card-body">
            <a href="{$openpa.content_link.full_link}#page-content"
               data-eurovoc="{$node|attribute('eu').data_text|wash()}"
               data-element="{$openpa.data_element.value|wash()}" class="d-block text-decoration-none">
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

            {if and($node|has_attribute('show_topic_children'), $node|attribute('show_topic_children').data_int|eq(1))}
                <div class="mt-4">
                    {foreach $node.children as $child}
                        {if topic_has_contents($child.contentobject_id)}
                        <a
                          class="chip chip-simple chip-primary {if $child.object.section_id|ne(1)}no-sezioni_per_tutti{/if}"
                          href="{$child.url_alias|ezurl(no)}"
                          data-eurovoc="{$child|attribute('eu').data_text|wash()}"
                          data-element="{object_handler($child).data_element.value|wash()}">
                            <span class="chip-label">{$child.name|wash()}</span>
                        </a>
                        {/if}
                    {/foreach}
                </div>
            {/if}
        </div>
    </div>
</div>
