{if count($exports)|gt(0)}
    {def $show_subtitle = false()}
    {foreach $exports as $export}
        {if $export.show_subtitle}
            {set $show_subtitle = true()}
        {/if}
    {/foreach}
    <div class="anac-export mt-4">
        <h3 class="h5">{'ANAC publication schemas'|i18n('bootstrapitalia/anac_export')}</h3>
        {if $show_subtitle}
            <p class="text-muted mb-3">{'Export of files according to the ANAC publication schema.'|i18n('bootstrapitalia/anac_export')}</p>
        {/if}
        {def $failed_exports = array()}
        {foreach $exports as $export}
            {if and($export.error, not($export.error_is_duplicate))}
                {set $failed_exports = $failed_exports|array_merge(array($export))}
            {/if}
        {/foreach}
        {if count($failed_exports)|gt(0)}
            <div class="alert alert-danger" role="alert">
                <p class="fw-semibold mb-2">{'Some ANAC exports are not up to date'|i18n('bootstrapitalia/anac_export')}</p>
                <p class="mb-2">{'A new export attempt will be made tomorrow. Fix the following errors:'|i18n('bootstrapitalia/anac_export')|wash()}</p>
                <ul class="mb-0 small">
                    {foreach $failed_exports as $export}
                        <li class="mb-2">
                            <strong>{$export.label|wash()}</strong>: {$export.error.message|wash()}
                            <br/><small class="text-muted">{'Last attempt: %date%'|i18n('bootstrapitalia/anac_export', null, hash('%date%', $export.error.date))}</small>
                        </li>
                    {/foreach}
                </ul>
            </div>
        {/if}
        <ul class="list-unstyled mb-2">
            {foreach $exports as $export}
                {if $export.is_anac}
                {foreach $export.latest_urls as $extension => $url}
                    <li class="mb-1">
                        {display_icon('it-file', 'svg', 'icon icon-sm icon-primary me-1')}<a class="btn btn-link p-0 text-decoration-underline" href="{$url|wash()}">{$export.label|wash()} ({$extension|upcase()|wash()})</a>
                        <small class="text-muted">— {'updated on'|i18n('bootstrapitalia/anac_export')} {$export.last_modified|wash()}{if $export.last_modified_time} {'at'|i18n('bootstrapitalia/anac_export')} {$export.last_modified_time|wash()}{/if}</small>
                    </li>
                {/foreach}
                {/if}
            {/foreach}
        </ul>
        {def $has_extra = false()}
        {foreach $exports as $export}
            {if and(not($export.is_anac), count($export.latest_urls)|gt(0))}
                {set $has_extra = true()}
            {/if}
        {/foreach}
        {if $has_extra}
            <h4 class="h6 mt-4 mb-1">{'Additional formats'|i18n('bootstrapitalia/anac_export')}</h4>
            <p class="text-muted small mb-2">{'Export of data in formats not provided by the ANAC publication schema.'|i18n('bootstrapitalia/anac_export')}</p>
        <ul class="list-unstyled mb-2">
            {foreach $exports as $export}
                {if not($export.is_anac)}
                {foreach $export.latest_urls as $extension => $url}
                    <li class="mb-1">
                        {display_icon('it-file', 'svg', 'icon icon-sm icon-primary me-1')}<a class="btn btn-link p-0 text-decoration-underline" href="{$url|wash()}">{$export.label|wash()} ({$extension|upcase()|wash()})</a>
                        <small class="text-muted">— {'updated on'|i18n('bootstrapitalia/anac_export')} {$export.last_modified|wash()}{if $export.last_modified_time} {'at'|i18n('bootstrapitalia/anac_export')} {$export.last_modified_time|wash()}{/if}</small>
                    </li>
                {/foreach}
                {/if}
            {/foreach}
        </ul>
        {/if}
        {def $has_history = false()
             $history_truncated = false()}
        {foreach $exports as $export}
            {foreach $export.versions as $version}
                {if not($version.isLatest)}
                    {set $has_history = true()}
                {/if}
            {/foreach}
            {if $export.versions_truncated}
                {set $history_truncated = true()}
            {/if}
        {/foreach}
        {if $has_history}
            <a class="btn-link btn-xs p-0 text-decoration-underline" data-bs-toggle="collapse" data-toggle="collapse" href="#anac-export-versions" role="button" aria-expanded="false" aria-controls="anac-export-versions">
                {'Previous versions'|i18n('bootstrapitalia/anac_export')}
            </a>
            <div class="collapse mt-2" id="anac-export-versions">
                <ul class="list-unstyled ps-3 border-start mb-0">
                    {foreach $exports as $export}
                        {foreach $export.versions as $version}
                            {if not($version.isLatest)}
                                <li class="mb-1">
                                    <small class="text-muted">{$version.dataUltimaModifica|wash()} — {$export.label|wash()}</small>
                                    —
                                    {foreach $version.urls as $extension => $url}
                                        <a class="btn-link btn-xs p-0 text-decoration-underline font-monospace" href="{$url|wash()}">{$url|explode('/')|extract_right(1)|implode('')|wash()}</a>
                                    {/foreach}
                                </li>
                            {/if}
                        {/foreach}
                    {/foreach}
                </ul>
                {if $history_truncated}
                    <p class="small text-muted ps-3 mt-2 mb-0">{'For each file the last 5 versions are listed. Older versions are kept: the address of each file contains the date of first publication and the date of last modification.'|i18n('bootstrapitalia/anac_export')}</p>
                {/if}
            </div>
        {/if}
    </div>
{/if}
