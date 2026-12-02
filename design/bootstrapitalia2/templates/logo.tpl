{def $placed_in_footer = cond(is_set($in_footer), $in_footer, false())}
{def $has_sticky_logo = and($placed_in_footer|not(), $pagedata.homepage|has_attribute('sticky_logo'), $pagedata.homepage|attribute('sticky_logo').data_type_string|eq('ezimage'))}
<div class="it-brand-wrapper{if $has_sticky_logo} has-sticky-logo{/if}">
{def $only_logo = cond(and( $pagedata.homepage|has_attribute('only_logo'), $pagedata.homepage|attribute('only_logo').data_int|eq(1) ), true(), false())}
{def $colorize_logo = cond(and(is_set($pagedata.header.logo.mime_type), $pagedata.header.logo.mime_type|eq('image/png'), and( $pagedata.homepage|has_attribute('colorize_logo'), $pagedata.homepage|attribute('colorize_logo').data_int|eq(1) )), true(), false())}
<a href="{'/'|ezurl(no)}"
   title="{'Go to homepage'|i18n('bootstrapitalia')}"
   {if and($only_logo, openpaini('GeneralSettings','tag_line', false()))} class="d-block{if openpaini('GeneralSettings','LogoAlignLeft','disabled')|ne('enabled')} text-center{/if}"{/if}>
    {if $pagedata.header.logo.url}
        <img class="icon{if $colorize_logo} colorize{/if}"
          alt="Logo {if $placed_in_footer}footer {/if}{if $only_logo}{ezini('SiteSettings','SiteName')}{/if}"
          src="{render_image($pagedata.header.logo.url|ezroot(no,full)).src}"
          style="width: auto !important;" />
    {/if}
    {* logo aggiuntivo opzionale: attributo "sticky_logo" (ezimage) della homepage, mostrato solo nella barra sticky al posto del logo principale *}
    {if $has_sticky_logo}
        <img class="icon sticky-extra-logo"
          alt="Logo {ezini('SiteSettings','SiteName')}"
          src="{render_image($pagedata.homepage|attribute('sticky_logo').content['header_logo'].full_path|ezroot(no,full)).src}"
          style="width: auto !important; display: none;" />
    {/if}
    <div class="it-brand-text">
        {if $only_logo|not()}
            {if $placed_in_footer}
                <h2>{ezini('SiteSettings','SiteName')}</h2>
            {else}
                <div class="it-brand-title">{ezini('SiteSettings','SiteName')}</div>
            {/if}
        {/if}
        {if openpaini('GeneralSettings','tag_line', false())}
            <div class="it-brand-tagline d-none d-md-block">{openpaini('GeneralSettings','tag_line')|wash()}</div>
        {/if}
    </div>
</a>
{undef $only_logo $colorize_logo $placed_in_footer $has_sticky_logo}
</div>
