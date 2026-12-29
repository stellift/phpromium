<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class UserAgentStyles
{
    public const SHEET = 'address,article,aside,blockquote,body,center,dd,details,div,dl,dt,fieldset,figcaption,figure,footer,form,h1,h2,h3,h4,h5,h6,header,hr,html,legend,main,nav,ol,p,pre,section,summary,ul,optgroup,search{display:block}
head,script,style,title,meta,link,template,iframe,video,audio,canvas,datalist,area,param,option,source,object,dialog:not([open]),[popover]:not(:popover-open),[hidden],input[type=hidden]{display:none}
li{display:list-item}table{display:table;border-spacing:2px;text-align:left}center>table,[align=center]>table{margin-left:auto;margin-right:auto}tr{display:table-row}td,th{display:table-cell;padding:1px}thead,tbody,tfoot{display:table-row-group}caption{display:block;text-align:center}
body{margin:8px}h1{font-size:2em;margin:.67em 0}h2{font-size:1.5em;margin:.83em 0}h3{font-size:1.17em;margin:1em 0}h4{margin:1.33em 0}h5{font-size:.83em;margin:1.67em 0}h6{font-size:.67em;margin:2.33em 0}
h1,h2,h3,h4,h5,h6,b,strong,th{font-weight:bold}th,center{text-align:center}p,dl,pre,ul,ol{margin:1em 0}li ul,li ol{margin:0}blockquote,figure{margin:1em 40px}dd{margin-left:40px}ul,ol{padding-left:40px}ul{list-style-type:disc}ul ul,ol ul{list-style-type:circle}ol{list-style-type:decimal}
i,em,cite,var,dfn{font-style:italic}pre,code,kbd,samp,tt{font-family:monospace;font-size:.8125em}pre{white-space:pre}pre code{font-size:1em}small,sub,sup{font-size:.83em}big{font-size:1.2em}
a:link{color:#0000ee;text-decoration:underline}u,ins{text-decoration:underline}s,del,strike{text-decoration:line-through}mark{background:#ff0}hr{border-top:1px solid #888;margin:8px 0}
input,button,select,textarea{display:inline-block;font-size:13.333px;font-weight:400;color:#000;background:#fff;border:1px solid #767676;padding:2px 6px;text-align:left;font-family:sans-serif;white-space:pre;text-decoration:none}
button,input[type=submit],input[type=button],input[type=reset]{background:#efefef;text-align:center}img,svg{display:inline-block}fieldset{border:1px solid #aaa;padding:8px}
slot{display:contents}details:not([open])>:not(summary){display:none}[popover]{position:fixed;left:0;right:0;top:0;bottom:0;width:fit-content;height:fit-content;margin:auto;border:solid;padding:.25em;background:#fff}dialog[open]{display:block;position:absolute;left:0;right:0;width:fit-content;margin:auto;border:solid;padding:1em;background:#fff}q::before{content:open-quote}q::after{content:close-quote}
a:any-link,summary{cursor:pointer}input,textarea{cursor:text}button,select,input:is([type=submit],[type=button],[type=reset],[type=checkbox],[type=radio]){cursor:default}
address{font-style:italic}[dir=rtl]{direction:rtl}abbr[title]{text-decoration:underline dotted}';
}
