#!/usr/bin/env python3
"""Build the design-system stylesheets from assets/css/src/*.src.css.

The sources use short scope macros so every rule can be written once and still win over the older layers:

  storefront (ds-front)             admin (ds-admin)                       builder (wb/css/ds.css)
  @c      html .wipishop            @c   body.wipishop-admin               @c   .wsb
  @ink    body.wsd-ink .wipishop    @ink body.wsd-ink                      @ink .wsb.wsd-ink
  @block  body.wsd-block .wipishop  ...                                    ...
  @<name>-dk   same, on the dark palette (data-theme="dark" and auto + prefers-color-scheme)

A macro may be followed by a selector tail:  "@ink .ws-btn:hover, @ink .ws-card { ... }"
  "@ink&.ws-app[data-sidebar=dark] .ws-side" attaches a compound to the scope element itself (no space).
Run:  python3 tools/build-ds.py        (the plugin loads the generated files)
"""
import os, re, sys

ROOT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..')
PRESETS = ['ink', 'block', 'luxe', 'pop']

TARGETS = {
    'ds-front': dict(
        src='assets/css/src/ds-front.src.css', out='assets/css/ds-front.css',
        base='html .wipishop', pre='body.wsd-{p} .wipishop',
        dark=lambda scope: [(scope + '[data-theme="dark"]', None), (scope + '[data-theme="auto"]', 'auto')],
    ),
    'ds-admin': dict(
        src='assets/css/src/ds-admin.src.css', out='assets/css/ds-admin.css',
        base='body.wipishop-admin', pre='body.wsd-{p}.wipishop-admin',
        dark=lambda scope: [('body.wsd-mode-dark' + scope.replace('body', '', 1), None), ('body.wsd-mode-auto' + scope.replace('body', '', 1), 'auto')],
    ),
    'ds-wipib': dict(
        src='assets/wb/css/src/ds.src.css', out='assets/wb/css/ds-wipib.css',
        base='.wipib', pre='.wipib.wsd-{p}',
        dark=lambda scope: [(scope + '.is-dark', None)],
        rename=[('.wsb-', '.wipib-'), ('.wsb', '.wipib')],
    ),
    'ds-builder': dict(
        src='assets/wb/css/src/ds.src.css', out='assets/wb/css/ds.css',
        base='.wsb', pre='.wsb.wsd-{p}',
        dark=lambda scope: [(scope + '.is-dark', None)],
    ),
}

MACRO = re.compile(r'^@(c|ink|block|luxe|pop)(-dk)?(?:&(\S*))?(?:\s+(.*))?$', re.S)


def split_top(s, sep=','):
    out, depth, cur, q = [], 0, '', None
    for ch in s:
        if q:
            cur += ch
            if ch == q:
                q = None
            continue
        if ch in '"\'':
            q = ch
            cur += ch
        elif ch in '([':
            depth += 1
            cur += ch
        elif ch in ')]':
            depth -= 1
            cur += ch
        elif ch == sep and depth == 0:
            out.append(cur)
            cur = ''
        else:
            cur += ch
    out.append(cur)
    return [x.strip() for x in out if x.strip()]


def expand(sel, cfg):
    """Return list of (selector, media) for one macro selector."""
    m = MACRO.match(sel.strip())
    if not m:
        return [(sel.strip(), None)]
    name, dk, att, tail = m.group(1), m.group(2), (m.group(3) or ''), (m.group(4) or '').strip()
    scope = cfg['base'] if name == 'c' else cfg['pre'].format(p=name)
    if not dk:
        return [((scope + att + (' ' + tail if tail else '')).strip(), None)]
    res = []
    for s, media in cfg['dark'](scope):
        res.append(((s + att + (' ' + tail if tail else '')).strip(), media))
    return res


def emit_rule(selectors, body, cfg):
    normal, auto = [], []
    for s in split_top(selectors):
        for out, media in expand(s, cfg):
            (auto if media == 'auto' else normal).append(out)
    css = ''
    if normal:
        css += ',\n'.join(normal) + '{' + body + '}\n'
    if auto:
        css += '@media (prefers-color-scheme:dark){' + ',\n'.join(auto) + '{' + body + '}}\n'
    return css


def process(text, cfg):
    text = re.sub(r'/\*.*?\*/', '', text, flags=re.S)
    out, i, n = '', 0, len(text)
    while i < n:
        j = text.find('{', i)
        if j < 0:
            out += text[i:]
            break
        head = text[i:j].strip()
        depth, k = 1, j + 1
        while k < n and depth:
            if text[k] == '{':
                depth += 1
            elif text[k] == '}':
                depth -= 1
            k += 1
        body = text[j + 1:k - 1]
        if re.match(r'^@(media|supports|container|layer)\b', head):
            out += head + '{' + process(body, cfg) + '}\n'
        elif re.match(r'^@(font-face|keyframes|-webkit-keyframes|page|property)\b', head):
            out += head + '{' + re.sub(r'\s+', ' ', body).strip() + '}\n'
        else:
            out += emit_rule(head, re.sub(r'\s+', ' ', body).strip(), cfg)
        i = k
    return out


def main():
    for name, cfg in TARGETS.items():
        src = os.path.join(ROOT, cfg['src'])
        if not os.path.exists(src):
            continue
        text = open(src, encoding='utf-8').read()
        for a, b in cfg.get('rename', []):
            text = text.replace(a, b)
        css = process(text, cfg)
        css = '/* WIPI design system (' + name + ') — generated by tools/build-ds.py from ' + cfg['src'] + '; edit the source, not this file. */\n' + css
        open(os.path.join(ROOT, cfg['out']), 'w', encoding='utf-8').write(css)
        print(name, len(css), 'bytes')


if __name__ == '__main__':
    main()
