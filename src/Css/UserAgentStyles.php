<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class UserAgentStyles
{
    public const QUIRKS = 'table{white-space:normal;line-height:normal;font-weight:normal;font-size:medium;font-variant:normal;font-style:normal;text-align:left}input:not([type=image]),textarea{box-sizing:border-box}form{margin-bottom:1em}img[align=left]{margin-right:3px}img[align=right]{margin-left:3px}';
    public const SHEET = 'address,article,aside,blockquote,body,center,dd,details,div,dl,dt,fieldset,figcaption,figure,footer,form,h1,h2,h3,h4,h5,h6,header,hr,html,legend,main,menu,dir,nav,ol,p,pre,section,summary,ul,optgroup,search{display:block}
head,script,style,title,meta,link,template,video,audio,canvas,datalist,area,param,option,source,object,dialog:not([open]),[popover]:not(:popover-open),[hidden],input[type=hidden]{display:none}
li{display:list-item}table{display:table;box-sizing:border-box;border-spacing:2px;text-align:left}center>table,[align=center]>table{margin-left:auto;margin-right:auto}tr{display:table-row}td,th{display:table-cell;padding:1px}thead,tbody,tfoot{display:table-row-group}caption{display:table-caption;text-align:center}
body{margin:8px}h1{font-size:2em;margin:.67em 0}h2{font-size:1.5em;margin:.83em 0}h3{font-size:1.17em;margin:1em 0}h4{margin:1.33em 0}h5{font-size:.83em;margin:1.67em 0}h6{font-size:.67em;margin:2.33em 0}
h1,h2,h3,h4,h5,h6,b,strong,th{font-weight:bold}th{text-align:center}center{text-align:-webkit-center}p,dl,pre,ul,ol,menu,dir{margin:1em 0}:is(dl,ul,ol,menu,dir) :is(dl,ul,ol,menu,dir){margin:0}blockquote,figure{margin:1em 40px}dd{margin-left:40px}ul,ol,menu,dir{padding-left:40px}ul,menu,dir{list-style-type:disc}:is(ul,ol,menu,dir) :is(ul,menu,dir){list-style-type:circle}:is(ul,ol,menu,dir) :is(ul,ol,menu,dir) :is(ul,menu,dir){list-style-type:square}ol{list-style-type:decimal}
i,em,cite,var,dfn{font-style:italic}pre,code,kbd,samp,tt{font-family:monospace}pre{white-space:pre}small,sub,sup{font-size:smaller}big{font-size:larger}
a:link{color:linktext;text-decoration:underline}u,ins{text-decoration:underline}s,del,strike{text-decoration:line-through}mark{background:mark;color:marktext}hr{border-top:1px solid #888;margin:8px 0}
input,button,select,textarea{display:inline-block;margin:0;font:13.3333px sans-serif;letter-spacing:normal;word-spacing:normal;text-transform:none;text-indent:0;text-shadow:none;color:fieldtext;background:field;border:2px inset light-dark(#767676,#858585);padding:1px 2px;text-align:left;text-decoration:none}
input,select{white-space:pre}textarea{font-family:monospace;white-space:pre-wrap;border:1px solid light-dark(#767676,#858585);padding:2px}select{border:1px solid light-dark(#767676,#858585);padding:0;box-sizing:border-box}
button,input[type=submit],input[type=button],input[type=reset]{border-style:outset;color:buttontext;background:buttonface;text-align:center;padding:1px 6px;box-sizing:border-box}input[type=search]{box-sizing:border-box}input[type=checkbox],input[type=radio]{box-sizing:border-box;padding:0;margin:3px 3px 3px 4px}input[type=radio]{margin:3px 3px 0 5px}img,svg{display:inline-block}fieldset{border:2px groove light-dark(#efefef,#6b6b6b);margin:0 2px;padding:.35em .75em .625em;min-width:min-content}legend{padding:0 2px}
iframe{border:2px inset}slot{display:contents}details:not([open])>:not(summary){display:none}details>summary:first-of-type{display:list-item;list-style:inside disclosure-closed}details[open]>summary:first-of-type{list-style-type:disclosure-open}[popover]{position:fixed;left:0;right:0;top:0;bottom:0;width:fit-content;height:fit-content;margin:auto;border:solid;padding:.25em;color:canvastext;background:canvas}dialog[open]{display:block;position:absolute;left:0;right:0;width:fit-content;margin:auto;border:solid;padding:1em;color:canvastext;background:canvas}q::before{content:open-quote}q::after{content:close-quote}
a:any-link,summary{cursor:pointer}input,textarea{cursor:text}button,select,input:is([type=submit],[type=button],[type=reset],[type=checkbox],[type=radio]){cursor:default}
input:is([type=date],[type=time],[type=datetime-local],[type=month],[type=week]){font-family:monospace}input[type=file]{border:0;padding:0;background:none}input[type=range]{border:0;padding:0;margin:2px;background:none}input[type=color]{box-sizing:border-box;width:50px;height:27px;border-width:1px;background:buttonface}select[multiple],select[size]:not([size="1"],[size="0"]){vertical-align:text-bottom}
input:disabled,textarea:disabled{color:light-dark(#545454,#aaa);background:light-dark(rgba(239,239,239,.3),#3b3b3b);border-color:light-dark(rgba(118,118,118,.3),#626262)}button:disabled,input:is([type=submit],[type=button],[type=reset]):disabled{color:light-dark(rgba(16,16,16,.3),rgba(255,255,255,.3));background:light-dark(rgba(239,239,239,.3),#363636);border-color:light-dark(rgba(118,118,118,.3),rgba(195,195,195,.3))}
address{font-style:italic}[dir=rtl]{direction:rtl}abbr[title]{text-decoration:underline dotted}';
}
