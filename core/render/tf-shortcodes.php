<?php
function render_content_html($html, $item = null)
{
    if (empty($html)) {
        return $item !== null ? (string) pl_apply_filter('render_content_html', '', $item) : '';
    }

    if (!empty($item['content_format']) && $item['content_format'] === 'markdown') {
        $html = _md_to_html($html);
    }

    $html = preg_replace_callback(
        '/class\s*=\s*"([^"]*\bc-col\b[^"]*)"/i',
        function ($m) {
            $cls = preg_replace('/\bopen\b/', '', $m[1]);
            return 'class="' . trim(preg_replace('/\s+/', ' ', $cls)) . '"';
        },
        $html
    );

    // Strip contenteditable attributes
    $html = preg_replace('/\s*contenteditable\s*=\s*"(?:true|false)"/i', '', $html);
    $html = preg_replace("/\s*contenteditable\s*=\s*'(?:true|false)'/i", '', $html);
    $html = preg_replace('/<button[^>]*\bclass\s*=\s*"[^"]*\b(?:c-del-btn|c-color-btn)\b[^"]*"[^>]*>.*?<\/button>/is', '', $html);

    // ── [gallery id="X"] ──────────────────────────────────────────────────────
    if ($item !== null && !empty($item['galleries']) && is_array($item['galleries'])) {
        $html = preg_replace_callback(
            '/\[gallery\s+id=["\']?(\d+)["\']?\]/i',
            function ($matches) use ($item) {
                $id = (int)$matches[1];
                if (!empty($item['galleries'][$id]['images'])) {
                    $g = $item['galleries'][$id];
                    return '<div class="inline-gallery">' . renderGallery($g['images'], $g['layout'] ?? 'grid') . '</div>';
                }
                return '<!-- gallery id=' . $matches[1] . ' not found -->';
            },
            $html
        );
    }

    // ── [toc] ─────────────────────────────────────────────────────────────────
    if (strpos($html, '[toc]') !== false) {
        $tocHeadings = [];
        $html = preg_replace_callback(
            '/<(h[23])([^>]*)>(.*?)<\/h[23]>/is',
            function ($m) use (&$tocHeadings) {
                $tag   = $m[1];
                $attrs = $m[2];
                $text  = html_entity_decode(strip_tags($m[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $id    = 'toc-' . sanitizeSlug($text);
                $tocHeadings[] = ['level' => (int)substr($tag, 1), 'id' => $id, 'text' => $text];
                // Always overwrite any existing id so the TOC link and heading anchor always match
                $attrs = preg_replace('/\s*id\s*=\s*(["\'][^"\']*["\']|\S+)/i', '', $attrs);
                $attrs = ' id="' . hsc($id) . '"' . $attrs;
                return "<{$tag}{$attrs}>{$m[3]}</{$tag}>";
            },
            $html
        );
        if (!empty($tocHeadings)) {
            $pageUrl = hsc(_sl_request_path());
            $tocLabel = __t('toc_label', 'On this page');
            $toc = '<nav class="sc-toc" data-label="' . hsc($tocLabel) . '"><ul>';
            foreach ($tocHeadings as $h) {
                $cls  = $h['level'] === 3 ? ' class="sc-toc-sub"' : '';
                $toc .= '<li' . $cls . '><a href="' . $pageUrl . '#' . hsc($h['id']) . '">' . hsc($h['text']) . '</a></li>';
            }
            $toc .= '</ul></nav>';
            $html = str_replace('[toc]', $toc, $html);
        }
    }

    // ── [callout type="info|warning|tip|danger"]...[/callout] ────────────────
    if (strpos($html, '[callout') !== false) {
        $html = preg_replace_callback(
            '/\[callout(?:\s+type=["\']?(\w+)["\']?)?\](.*?)\[\/callout\]/is',
            function ($m) {
                $type    = strtolower($m[1] ?: 'info');
                $allowed = ['info', 'warning', 'tip', 'danger'];
                if (!in_array($type, $allowed)) $type = 'info';
                $icons = ['info' => '&#x2139;&#xFE0F;', 'warning' => '&#x26A0;&#xFE0F;', 'tip' => '&#x1F4A1;', 'danger' => '&#x1F6AB;'];
                return '<div class="sc-callout sc-callout-' . $type . '">'
                     . '<span class="sc-callout-icon">' . $icons[$type] . '</span>'
                     . '<div class="sc-callout-body">' . trim($m[2]) . '</div>'
                     . '</div>';
            },
            $html
        );
    }

    // ── [quote author="Name"]...[/quote] ──────────────────────────────────────
    if (strpos($html, '[quote') !== false) {
        $html = preg_replace_callback(
            '/\[quote(?:\s+author=["\']([^"\']*)["\'])?\](.*?)\[\/quote\]/is',
            function ($m) {
                $author = hsc(trim($m[1] ?? ''));
                $footer = $author ? '<footer>&#x2014; ' . $author . '</footer>' : '';
                return '<blockquote class="sc-quote">' . trim($m[2]) . $footer . '</blockquote>';
            },
            $html
        );
    }

    // ── [button url="..." label="..." style="primary|secondary|outline"] ──────
    if (strpos($html, '[button') !== false) {
        $html = preg_replace_callback(
            '/\[button([^\]]*)\]/i',
            function ($m) {
                $attrs  = _shortcode_parse_attrs($m[1]);
                $url    = hsc($attrs['url']   ?? '#');
                $label  = hsc($attrs['label'] ?? 'Click');
                $styles = ['primary', 'secondary', 'outline'];
                $style  = in_array($attrs['style'] ?? '', $styles) ? $attrs['style'] : 'primary';
                $target = !empty($attrs['target']) ? ' target="' . hsc($attrs['target']) . '"' : '';
                return '<a href="' . $url . '" class="sc-btn sc-btn-' . $style . '"' . $target . '>' . $label . '</a>';
            },
            $html
        );
    }

    // ── [recent_articles limit="N" tag="slug" category="slug"] ───────────────
    if (strpos($html, '[recent_articles') !== false) {
        $html = preg_replace_callback(
            '/\[recent_articles([^\]]*)\]/i',
            function ($m) {
                $attrs    = _shortcode_parse_attrs($m[1]);
                $limit    = max(1, min(20, (int)($attrs['limit'] ?? 3)));
                return render_recent_articles_shortcode($limit, $attrs['tag'] ?? '', $attrs['category'] ?? '');
            },
            $html
        );
    }

    // ── [recent_projects limit="N"] ───────────────────────────────────────────
    if (strpos($html, '[recent_projects') !== false) {
        $html = preg_replace_callback(
            '/\[recent_projects([^\]]*)\]/i',
            function ($m) {
                $attrs = _shortcode_parse_attrs($m[1]);
                return render_recent_projects_shortcode(max(1, min(20, (int)($attrs['limit'] ?? 3))));
            },
            $html
        );
    }

    // ── [articles_by_tag tag="slug" limit="N"] ────────────────────────────────
    if (strpos($html, '[articles_by_tag') !== false) {
        $html = preg_replace_callback(
            '/\[articles_by_tag([^\]]*)\]/i',
            function ($m) {
                $attrs = _shortcode_parse_attrs($m[1]);
                return render_articles_by_tag_shortcode($attrs['tag'] ?? '', max(1, min(20, (int)($attrs['limit'] ?? 5))));
            },
            $html
        );
    }

    // ── [contact_form] ────────────────────────────────────────────────────────
    if (strpos($html, '[contact_form]') !== false) {
        $html = preg_replace_callback(
            '/\[contact_form\]/i',
            fn() => render_contact_form_html(),
            $html
        );
    }

    // <base href> points at the site root, so a bare href="#x" in content would
    // resolve to the homepage instead of the current page — prefix it with the
    // current page's path, same fix [toc] above already applies to its own links.
    if (strpos($html, 'href="#') !== false || strpos($html, "href='#") !== false) {
        $pageUrl = hsc(_sl_request_path(), ENT_QUOTES);
        $html = preg_replace_callback(
            '/(?<=\s)(href\s*=\s*)(["\'])#([^"\']+)\2/i',
            fn($m) => $m[1] . $m[2] . $pageUrl . '#' . $m[3] . $m[2],
            $html
        );
    }

    $html = apply_theme_filters('the_content', $html);
    return pl_apply_filter('render_content_html', $html, $item);
}

// ── Excerpt & attribute helpers ───────────────────────────────────────────────
function _clean_excerpt(string $html, int $length = 150): string
{
    $text = preg_replace('/\[[^\]]+\].*?\[\/[^\]]+\]/s', '', $html); // wrapped shortcodes
    $text = preg_replace('/\[[^\]]*\]/', '', $text);                   // self-closing shortcodes
    $text = strip_tags($text);
    $text = trim(preg_replace('/\s+/', ' ', $text));

    if (mb_strlen($text) <= $length) {
        return $text;
    }
    $cut       = mb_substr($text, 0, $length);
    $lastSpace = mb_strrpos($cut, ' ');
    return $lastSpace !== false ? mb_substr($cut, 0, $lastSpace) : $cut;
}

function _shortcode_parse_attrs(string $str): array
{
    $attrs = [];
    preg_match_all('/(\w+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s\]]+))/', $str, $m, PREG_SET_ORDER);
    foreach ($m as $match) {
        $attrs[$match[1]] = $match[2] !== '' ? $match[2] : (($match[3] ?? '') !== '' ? $match[3] : ($match[4] ?? ''));
    }
    return $attrs;
}

// ── Shortcode render functions ────────────────────────────────────────────────
function render_recent_articles_shortcode(int $limit, string $tag = '', string $category = ''): string
{
    $articles = sl_load_index('article');

    if (!empty($tag)) {
        $tagSlug  = sanitizeSlug($tag);
        $articles = array_filter($articles, function ($a) use ($tagSlug) {
            if (empty($a['tags']) || !is_array($a['tags'])) return false;
            foreach ($a['tags'] as $t) {
                if (sanitizeSlug($t) === $tagSlug) return true;
            }
            return false;
        });
    }

    if (!empty($category)) {
        $catSlug  = sanitizeSlug($category);
        $articles = array_filter($articles, fn($a) => sanitizeSlug($a['category'] ?? '') === $catSlug);
    }

    usort($articles, fn($a, $b) => strcmp($b['date'] ?? '', $a['date'] ?? ''));
    $articles = array_slice(array_values($articles), 0, $limit);

    if (empty($articles)) {
        return '<!-- [recent_articles]: no results -->';
    }

    $html = '<section class="articles-grid sc-articles-grid">';
    foreach ($articles as $a) {
        $slug    = !empty($a['custom_slug']) ? $a['custom_slug'] : $a['slug'];
        $catPath = !empty($a['category']) ? sanitizeSlug($a['category']) : null;
        $url     = cleanUrl('article', $slug, null, $catPath);

        if (!empty($a['summary'])) {
            $summary = $a['summary'];
        } elseif (!empty($a['content'])) {
            $summary = _clean_excerpt($a['content'], 150);
        } else {
            $_fs     = $a['_file'] ?? (!empty($a['custom_slug']) ? $a['custom_slug'] : ($a['slug'] ?? ''));
            $_full   = $_fs !== '' ? sl_load_item('article', $_fs) : null;
            $summary = $_full !== null ? _clean_excerpt($_full['content'] ?? '', 150) : '';
        }

        $html .= '<article class="article-card">';
        if (!empty($a['image'])) {
            $html .= '<div class="article-thumbnail"><a href="' . $url . '">'
                   . '<img src="' . getBaseUrl() . hsc(get_thumb_src($a['image'])) . '" alt="' . hsc(!empty($a['image_alt']) ? $a['image_alt'] : $a['title']) . '" loading="lazy"' . _image_dimensions_attr(get_thumb_src($a['image'])) . '>'
                   . '</a></div>';
        }
        $html .= '<div class="article-details">';
        $html .= '<h3><a href="' . $url . '">' . hsc($a['title']) . '</a></h3>';
        if (!empty($a['date']) && !empty($a['show_date'])) {
            $html .= '<div class="article-date">' . hsc(format_date($a['date'])) . '</div>';
        }
        if (!empty($a['tags']) && is_array($a['tags'])) {
            $html .= '<div class="article-tags">';
            foreach ($a['tags'] as $t) {
                $html .= '<a href="' . getBaseUrl() . url_slug('tag') . '/' . sanitizeSlug($t) . '/" class="tag-link">' . hsc($t) . '</a>';
            }
            $html .= '</div>';
        }
        if (!empty($summary)) {
            $ellipsis = empty($a['summary']) ? '&#8230;' : '';
            $html .= '<div class="article-summary">' . hsc($summary) . $ellipsis . '</div>';
        }
        $html .= '</div>';
        $html .= '<a href="' . $url . '" class="read-more">' . __t('read_more', 'Read more') . '</a>';
        $html .= '</article>';
    }
    $html .= '</section>';
    return $html;
}

function render_recent_projects_shortcode(int $limit): string
{
    $projects = sl_load_index('project');

    usort($projects, fn($a, $b) => strcmp($b['date'] ?? '', $a['date'] ?? ''));
    $projects = array_slice($projects, 0, $limit);

    if (empty($projects)) {
        return '<!-- [recent_projects]: no results -->';
    }

    $html = '<section class="projects-grid sc-projects-grid">';
    foreach ($projects as $p) {
        $slug      = !empty($p['custom_slug']) ? $p['custom_slug'] : $p['slug'];
        $catPath   = !empty($p['category']) ? sanitizeSlug($p['category']) : null;
        $url       = cleanUrl('project', $slug, null, $catPath);
        $desc      = decodeHtmlEntities($p['meta_description'] ?? $p['description'] ?? '');
        $cardClass = !empty($p['image']) ? 'project-card' : 'project-card project-card-no-image';

        $html .= '<article class="' . $cardClass . '">';
        if (!empty($p['image'])) {
            $html .= '<div class="project-thumbnail">'
                   . '<img src="' . getBaseUrl() . hsc(get_thumb_src($p['image'])) . '" alt="' . hsc(!empty($p['image_alt']) ? $p['image_alt'] : $p['title']) . '" loading="lazy"' . _image_dimensions_attr(get_thumb_src($p['image'])) . '>'
                   . '</div>';
        }
        $html .= '<div class="project-overlay">';
        $html .= '<h3>' . hsc($p['title']) . '</h3>';
        if (!empty($desc)) {
            $html .= '<div class="project-excerpt">' . hsc($desc) . '</div>';
        }
        $html .= '<a href="' . $url . '" class="view-project">' . __t('view_project', 'View project') . '</a>';
        $html .= '</div></article>';
    }
    $html .= '</section>';
    return $html;
}

function render_articles_by_tag_shortcode(string $tag, int $limit): string
{
    return render_recent_articles_shortcode($limit, $tag);
}

// ── Contact form ──────────────────────────────────────────────────────────────
function _contact_generate_csrf(): string
{
    $secretFile = CMS_ROOT . '/private/contact.secret';
    if (file_exists($secretFile)) {
        $secret = trim(file_get_contents($secretFile));
        if (strlen($secret) === 64) {
            $ts = time();
            return $ts . '.' . hash_hmac('sha256', (string)$ts, $secret);
        }
    }
    $secret = bin2hex(random_bytes(32));
    @file_put_contents($secretFile, $secret, LOCK_EX);
    $ts = time();
    return $ts . '.' . hash_hmac('sha256', (string)$ts, $secret);
}

function render_contact_form_html(): string
{
    static $cssInjected = false;
    $cssLink = '';
    if (!$cssInjected) {
        $theme       = loadConfig()['active_theme'] ?? 'default';
        $cssLink     = '<link rel="stylesheet" href="' . getBaseUrl() . 'theme/' . hsc($theme) . '/css/contact.css">' . "\n";
        $cssInjected = true;
    }

    $settings        = loadConfig();
    $hcaptchaSiteKey = trim($settings['hcaptcha_site_key'] ?? '');
    $hcaptchaEnabled = !empty($hcaptchaSiteKey);
    $csrfToken       = _contact_generate_csrf();

    $labelName    = __t('contact_name',        'Name');
    $labelEmail   = __t('contact_email_field', 'Email');
    $labelMessage = __t('contact_message',     'Message');
    $labelSubmit  = __t('contact_submit',      'Send message');
    $placeholderN = __t('contact_name_ph',     'Your name');
    $placeholderE = __t('contact_email_ph',    'Your email address');
    $placeholderM = __t('contact_message_ph',  "Your message\u2026");

    $statusHtml = '';
    if (isset($_GET['contact_sent']) && $_GET['contact_sent'] === '1') {
        $msg        = hsc($settings['contact_success_message'] ?? __t('contact_sent_ok', 'Your message has been sent. Thank you!'));
        $statusHtml = '<p class="contact-status success">' . $msg . '</p>' . "\n";
    } elseif (!empty($_GET['contact_error'])) {
        $msg        = hsc($settings['contact_error_message'] ?? __t('contact_sent_error', 'An error occurred. Please try again.'));
        $statusHtml = '<p class="contact-status error">' . $msg . '</p>' . "\n";
    }

    $handlerUrl = getBaseUrl() . 'core/contact-process.php';
    $timestamp  = time();

    $html  = $cssLink;
    if ($hcaptchaEnabled) {
        $html .= '<script src="https://js.hcaptcha.com/1/api.js" async defer></script>' . "\n";
    }
    $html .= $statusHtml;
    $html .= '<form class="contact-form" method="post" action="' . hsc($handlerUrl) . '" novalidate>' . "\n";
    $html .= '<input type="hidden" name="_csrf" value="' . hsc($csrfToken) . '">' . "\n";
    $html .= '<input type="hidden" name="_ft"   value="' . $timestamp . '">' . "\n";
    $html .= '<input type="text" name="_hp" value="" tabindex="-1" autocomplete="off" style="display:none!important;position:absolute;left:-9999px;" aria-hidden="true">' . "\n";

    $html .= '<div class="contact-field"><label for="contact_name">'
           . hsc($labelName) . ' <span class="required-mark" aria-hidden="true">*</span></label>'
           . '<input type="text" id="contact_name" name="contact_name" placeholder="' . hsc($placeholderN) . '" required autocomplete="name" maxlength="100"></div>' . "\n";

    $html .= '<div class="contact-field"><label for="contact_email">'
           . hsc($labelEmail) . ' <span class="required-mark" aria-hidden="true">*</span></label>'
           . '<input type="email" id="contact_email" name="contact_email" placeholder="' . hsc($placeholderE) . '" required autocomplete="email" maxlength="254"></div>' . "\n";

    $html .= '<div class="contact-field"><label for="contact_message">'
           . hsc($labelMessage) . ' <span class="required-mark" aria-hidden="true">*</span></label>'
           . '<textarea id="contact_message" name="contact_message" rows="6" placeholder="' . hsc($placeholderM) . '" required minlength="10" maxlength="5000"></textarea></div>' . "\n";

    if ($hcaptchaEnabled) {
        $html .= '<div class="contact-field"><div class="h-captcha" data-sitekey="' . hsc($hcaptchaSiteKey) . '"></div></div>' . "\n";
    }

    $html .= '<div class="contact-field contact-submit"><button type="submit">' . hsc($labelSubmit) . '</button></div>' . "\n";
    $html .= '</form>' . "\n";

    return $html;
}