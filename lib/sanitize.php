<?php
/**
 * 富文本 HTML 白名单净化
 *
 * 用户提交的是富文本 HTML，直接输出会有 XSS 风险。
 * 这里按白名单保留允许的标签与属性，展开非法标签、剔除脚本、过滤危险链接与 CSS。
 */

/**
 * 净化入口：返回可安全渲染的 HTML 片段。
 */
function sanitize_html(string $html): string
{
    $html = trim($html);
    if ($html === '') {
        return '';
    }

    // 允许的标签 => 允许保留的属性
    $allowed = [
        'p'          => ['style'],
        'br'         => [],
        'div'        => ['style'],
        'span'       => ['style'],
        'b'          => [],
        'strong'     => [],
        'i'          => [],
        'em'         => [],
        'u'          => [],
        's'          => [],
        'strike'     => [],
        'del'        => [],
        'ins'        => [],
        'mark'       => ['style'],
        'sub'        => [],
        'sup'        => [],
        'h1'         => ['style'],
        'h2'         => ['style'],
        'h3'         => ['style'],
        'h4'         => ['style'],
        'h5'         => ['style'],
        'h6'         => ['style'],
        'ul'         => ['style'],
        'ol'         => ['style'],
        'li'         => ['style'],
        'blockquote' => ['style'],
        'pre'        => [],
        'code'       => [],
        'hr'         => [],
        'a'          => ['href', 'title'],
        'font'       => ['color'],
        'table'      => [],
        'thead'      => [],
        'tbody'      => [],
        'tr'         => [],
        'td'         => [],
        'th'         => [],
    ];

    $doc = new DOMDocument('1.0', 'UTF-8');
    libxml_use_internal_errors(true);
    $doc->loadHTML(
        '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body>'
        . $html .
        '</body></html>',
        LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
    );
    libxml_clear_errors();

    $body = $doc->getElementsByTagName('body')->item(0);
    if ($body === null) {
        return '';
    }

    clean_children($body, $allowed);

    // 取出 body 内部 HTML
    $out = '';
    foreach ($body->childNodes as $child) {
        $out .= $doc->saveHTML($child);
    }

    return trim($out);
}

/**
 * 递归清理某个节点的所有子节点。
 */
function clean_children(DOMNode $parent, array $allowed): void
{
    $child = $parent->firstChild;

    while ($child !== null) {
        $next = $child->nextSibling;

        if ($child->nodeType === XML_COMMENT_NODE) {
            $parent->removeChild($child);
        } elseif ($child->nodeType === XML_ELEMENT_NODE) {
            $tag = strtolower($child->nodeName);

            // script / style 直接整体丢弃
            if ($tag === 'script' || $tag === 'style' || $tag === 'iframe' || $tag === 'object' || $tag === 'embed') {
                $parent->removeChild($child);
            } elseif (!isset($allowed[$tag])) {
                // 不在白名单：先清理内部，再用其子节点替换它（保留文字）
                clean_children($child, $allowed);
                while ($child->firstChild !== null) {
                    $parent->insertBefore($child->firstChild, $child);
                }
                $parent->removeChild($child);
            } else {
                clean_attributes($child, $allowed[$tag]);
                clean_children($child, $allowed);
            }
        }

        $child = $next;
    }
}

/**
 * 清理单个元素的属性。
 */
function clean_attributes(DOMElement $el, array $allowedAttrs): void
{
    for ($i = $el->attributes->length - 1; $i >= 0; $i--) {
        $attr = $el->attributes->item($i);
        $name = strtolower($attr->nodeName);

        if (!in_array($name, $allowedAttrs, true)) {
            $el->removeAttribute($attr->nodeName);
            continue;
        }

        $value = (string)$attr->nodeValue;

        if ($name === 'href') {
            $safe = safe_href($value);
            if ($safe === null) {
                $el->removeAttribute($attr->nodeName);
            } else {
                $el->setAttribute('href', $safe);
                $el->setAttribute('target', '_blank');
                $el->setAttribute('rel', 'noopener noreferrer nofollow');
            }
        } elseif ($name === 'style') {
            $clean = sanitize_style($value);
            if ($clean === '') {
                $el->removeAttribute($attr->nodeName);
            } else {
                $el->setAttribute('style', $clean);
            }
        } elseif ($name === 'color') {
            $clean = sanitize_color($value);
            if ($clean === null) {
                $el->removeAttribute($attr->nodeName);
            } else {
                $el->setAttribute('color', $clean);
            }
        }
    }
}

/**
 * 只允许 http(s) / mailto / tel 以及站内绝对路径。
 */
function safe_href(string $url): ?string
{
    $u = trim($url);
    if ($u === '') {
        return null;
    }

    // 去掉可能用于绕过的不可见字符
    $probe = preg_replace('/[\x00-\x20\x7f]+/', '', strtolower($u));

    if (preg_match('#^(https?|mailto|tel):#', $probe)) {
        return $u;
    }
    if (substr($u, 0, 1) === '/' && substr($probe, 0, 2) !== '//') {
        return $u;
    }
    return null;
}

/**
 * 只保留少量安全 CSS 声明，过滤 url()/expression 等危险写法。
 */
function sanitize_style(string $style): string
{
    $allowedProps = [
        'color', 'background-color', 'text-align', 'font-weight',
        'font-style', 'font-size', 'text-decoration', 'text-decoration-line',
        'line-height', 'letter-spacing',
    ];

    $out = [];
    foreach (explode(';', $style) as $piece) {
        $piece = trim($piece);
        if ($piece === '' || strpos($piece, ':') === false) {
            continue;
        }
        [$prop, $value] = array_map('trim', explode(':', $piece, 2));
        $prop = strtolower($prop);

        if (!in_array($prop, $allowedProps, true)) {
            continue;
        }
        if (preg_match('/expression|javascript|vbscript|url\s*\(|@import|behavior|\\\\/i', $value)) {
            continue;
        }
        if (!preg_match('/^[#a-z0-9\s,.()%\'"-]+$/i', $value)) {
            continue;
        }
        $out[] = $prop . ': ' . $value;
    }

    return implode('; ', $out);
}

/**
 * 颜色取值校验（#hex / rgb() / 颜色名）。
 */
function sanitize_color(string $value): ?string
{
    $v = trim($value);
    if (preg_match('/^#[0-9a-fA-F]{3,8}$/', $v)) {
        return $v;
    }
    if (preg_match('/^rgba?\(\s*[0-9,\s.%]+\)$/i', $v)) {
        return $v;
    }
    if (preg_match('/^[a-zA-Z]{3,20}$/', $v)) {
        return $v;
    }
    return null;
}

/**
 * 从净化后的 HTML 中提取纯文本，用于判断是否为空 / 生成摘要。
 */
function html_to_text(string $html): string
{
    $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = str_replace(["\xc2\xa0", "\u{3000}"], ' ', $text);
    return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
}
