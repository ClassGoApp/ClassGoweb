{!! html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</div>', '</li>'], "\n", $greeting ?? '')), ENT_QUOTES, 'UTF-8') !!}

{!! html_entity_decode(strip_tags(preg_replace('/<a\s+[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is', '$2 ($1)', str_replace(['<br>', '<br/>', '<br />', '</p>', '</div>', '</li>'], "\n", $content ?? ''))), ENT_QUOTES, 'UTF-8') !!}

@if(!empty($signature))
{!! html_entity_decode(strip_tags($signature), ENT_QUOTES, 'UTF-8') !!}
@endif

@if(!empty($copyright))
{!! html_entity_decode(strip_tags($copyright), ENT_QUOTES, 'UTF-8') !!}
@endif
