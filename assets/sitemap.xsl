<?xml version="1.0" encoding="UTF-8"?>
<xsl:stylesheet version="1.0" xmlns:xsl="http://www.w3.org/1999/XSL/Transform" xmlns:s="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1" exclude-result-prefixes="s image">
<xsl:output method="html" encoding="UTF-8" indent="yes"/>
<xsl:template match="/">
<html lang="{{lang}}">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1"/>
<meta name="robots" content="noindex"/>
<title>{{title}}</title>
<style>
:root{color-scheme:light dark;--bg:#fafafa;--fg:#1d1d27;--muted:#6b6b7b;--line:#e6e6ee;--accent:#6d4aff}
@media (prefers-color-scheme:dark){:root{--bg:#121218;--fg:#ececf3;--muted:#9b9bab;--line:#2a2a36;--accent:#9d86ff}}
body{margin:0;background:var(--bg);color:var(--fg);font:15px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif}
main{max-width:1100px;margin:0 auto;padding:32px 16px}
h1{font-size:24px;margin:0 0 6px}p{color:var(--muted);margin:0 0 20px}
.count{display:inline-block;margin-bottom:12px;font-weight:600}
table{width:100%;border-collapse:collapse;font-size:14px}
th,td{text-align:left;padding:9px 10px;border-bottom:1px solid var(--line);vertical-align:top}
th{font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:var(--muted)}
td.url{word-break:break-all}a{color:var(--accent);text-decoration:none}a:hover{text-decoration:underline}
td.num{white-space:nowrap;color:var(--muted)}
</style>
</head>
<body><main>
<h1>{{title}}</h1>
<p>{{intro}}</p>
<xsl:choose>
<xsl:when test="s:sitemapindex">
<span class="count">{{count}}: <xsl:value-of select="count(s:sitemapindex/s:sitemap)"/></span>
<table><thead><tr><th>{{url}}</th><th>{{mod}}</th></tr></thead><tbody>
<xsl:for-each select="s:sitemapindex/s:sitemap">
<tr><td class="url"><a href="{s:loc}"><xsl:value-of select="s:loc"/></a></td><td class="num"><xsl:value-of select="substring(s:lastmod,1,10)"/></td></tr>
</xsl:for-each>
</tbody></table>
</xsl:when>
<xsl:otherwise>
<span class="count">{{count}}: <xsl:value-of select="count(s:urlset/s:url)"/></span>
<table><thead><tr><th>{{url}}</th><th>{{images}}</th><th>{{mod}}</th></tr></thead><tbody>
<xsl:for-each select="s:urlset/s:url">
<tr><td class="url"><a href="{s:loc}"><xsl:value-of select="s:loc"/></a></td><td class="num"><xsl:value-of select="count(image:image)"/></td><td class="num"><xsl:value-of select="substring(s:lastmod,1,10)"/></td></tr>
</xsl:for-each>
</tbody></table>
</xsl:otherwise>
</xsl:choose>
</main></body>
</html>
</xsl:template>
</xsl:stylesheet>
