{* Proposte ricevute di una variante urbanistica: una card per proposta, con lo stesso aspetto delle altre relazioni
   della scheda (card teaser info), ma senza link alla scheda della proposta (contenuto di servizio). *}
{if $attribute.has_content}
<div class="urban-proposals card-wrapper card-column my-3" data-bs-toggle="masonry">
    {foreach $attribute.content.relation_list as $index => $item}
        {def $proposal = fetch(content, node, hash(node_id, $item.node_id))}
        {if and($proposal, $proposal.can_read)}
        {def $map = $proposal.data_map}
        <div data-object_id="{$proposal.contentobject_id}" class="font-sans-serif card card-teaser card-teaser-info rounded shadow-sm p-3 card-teaser-info-width mt-0 mb-3" style="z-index: {100|sub($index)}">
            <div class="card-body">
                <p class="card-title text-paragraph-regular-medium-semi mb-3">
                    {if $map.proponent.has_content}{attribute_view_gui attribute=$map.proponent}{else}{$proposal.name|wash()}{/if}
                </p>
                <div class="card-text u-main-black">
                    {if $map.subject.has_content}
                        <p class="mb-2">{$map.subject.content|wash()|nl2br}</p>
                    {/if}
                    {if $map.document.has_content}
                        {foreach $map.document.content.relation_list as $docItem}
                            {def $doc = fetch(content, node, hash(node_id, $docItem.node_id))}
                            {if and($doc, $doc.can_read)}
                                <p class="mb-0"><a href="{$doc.url_alias|ezurl(no)}">{$doc.name|wash()}</a></p>
                            {/if}
                            {undef $doc}
                        {/foreach}
                    {/if}
                </div>
            </div>
        </div>
        {undef $map}
        {/if}
        {undef $proposal}
    {/foreach}
</div>
{/if}
