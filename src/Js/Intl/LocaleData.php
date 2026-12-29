<?php

declare(strict_types=1);

namespace Phpromium\Js\Intl;

final class LocaleData
{
    public const DATES = [
        'en' => [
            'months' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
            'shortMonths' => ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
            'weekdays' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
            'shortWeekdays' => ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'],
            'longSeparator' => ' at ',
            'zones' => ['UTC' => 'Coordinated Universal Time', 'America/Sao_Paulo' => 'Brasilia Standard Time'],
        ],
        'pt' => [
            'months' => ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'],
            'shortMonths' => ['jan.', 'fev.', 'mar.', 'abr.', 'mai.', 'jun.', 'jul.', 'ago.', 'set.', 'out.', 'nov.', 'dez.'],
            'weekdays' => ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'],
            'shortWeekdays' => ['dom.', 'seg.', 'ter.', 'qua.', 'qui.', 'sex.', 'sáb.'],
            'longSeparator' => ' às ',
            'zones' => ['UTC' => 'Tempo universal coordenado', 'America/Sao_Paulo' => 'Horário Padrão de Brasília'],
        ],
    ];

    public const NUMBERS = [
        'en' => ['decimal' => '.', 'group' => ',', 'currencyGap' => ''],
        'pt' => ['decimal' => ',', 'group' => '.', 'currencyGap' => "\u{A0}"],
    ];

    public const COMPACT = [
        'en' => [
            'short' => ['', 'K', 'M', 'B', 'T'],
            'long' => [['', ''], [' thousand', ' thousand'], [' million', ' million'], [' billion', ' billion'], [' trillion', ' trillion']],
        ],
        'pt' => [
            'short' => ['', "\u{A0}mil", "\u{A0}mi", "\u{A0}bi", "\u{A0}tri"],
            'long' => [['', ''], [' mil', ' mil'], [' milhão', ' milhões'], [' bilhão', ' bilhões'], [' trilhão', ' trilhões']],
        ],
    ];

    public const CURRENCY_SYMBOLS = [
        'en' => [
            'USD' => '$', 'EUR' => '€', 'GBP' => '£', 'JPY' => '¥', 'BRL' => 'R$', 'INR' => '₹', 'KRW' => '₩', 'CNY' => 'CN¥', 'CAD' => 'CA$', 'AUD' => 'A$',
            'MXN' => 'MX$', 'NZD' => 'NZ$', 'HKD' => 'HK$', 'TWD' => 'NT$', 'ILS' => '₪', 'VND' => '₫', 'PHP' => '₱',
        ],
        'pt' => [
            'USD' => 'US$', 'EUR' => '€', 'GBP' => '£', 'JPY' => 'JP¥', 'BRL' => 'R$', 'INR' => '₹', 'KRW' => '₩', 'CNY' => 'CN¥', 'CAD' => 'CA$', 'AUD' => 'AU$',
            'MXN' => 'MX$', 'NZD' => 'NZ$', 'HKD' => 'HK$', 'TWD' => 'NT$', 'ILS' => '₪', 'VND' => '₫', 'PHP' => '₱',
        ],
    ];

    public const CURRENCY_NAMES = [
        'en' => ['USD' => ['US dollar', 'US dollars'], 'EUR' => ['euro', 'euros'], 'BRL' => ['Brazilian real', 'Brazilian reals'], 'GBP' => ['British pound', 'British pounds'], 'JPY' => ['Japanese yen', 'Japanese yen']],
        'pt' => ['USD' => ['Dólar americano', 'Dólares americanos'], 'EUR' => ['Euro', 'Euros'], 'BRL' => ['Real brasileiro', 'Reais brasileiros'], 'GBP' => ['Libra esterlina', 'Libras esterlinas'], 'JPY' => ['Iene japonês', 'Ienes japoneses']],
    ];

    public const CURRENCIES_WITHOUT_CENTS = ['JPY', 'KRW', 'VND', 'CLP', 'ISK', 'PYG', 'UGX', 'XAF', 'XOF', 'XPF'];

    public const UNIT_SYMBOLS = [
        'bit' => 'bit', 'byte' => 'byte', 'kilobit' => 'kb', 'kilobyte' => 'kB', 'megabit' => 'Mb', 'megabyte' => 'MB', 'gigabit' => 'Gb', 'gigabyte' => 'GB',
        'terabyte' => 'TB', 'petabyte' => 'PB', 'meter' => 'm', 'centimeter' => 'cm', 'millimeter' => 'mm', 'kilometer' => 'km', 'mile' => 'mi', 'foot' => 'ft', 'inch' => 'in',
        'gram' => 'g', 'kilogram' => 'kg', 'liter' => 'L', 'milliliter' => 'mL', 'millisecond' => 'ms', 'second' => 's', 'minute' => 'min', 'hour' => 'h',
        'celsius' => '°C', 'fahrenheit' => '°F', 'percent' => '%', 'kilometer-per-hour' => 'km/h',
    ];

    public const UNIT_NAMES = [
        'en' => [
            'bit' => ['bit', 'bits'], 'byte' => ['byte', 'bytes'], 'kilobyte' => ['kilobyte', 'kilobytes'], 'megabyte' => ['megabyte', 'megabytes'], 'gigabyte' => ['gigabyte', 'gigabytes'],
            'meter' => ['meter', 'meters'], 'kilometer' => ['kilometer', 'kilometers'], 'mile' => ['mile', 'miles'], 'gram' => ['gram', 'grams'], 'kilogram' => ['kilogram', 'kilograms'],
            'liter' => ['liter', 'liters'], 'millisecond' => ['millisecond', 'milliseconds'], 'second' => ['second', 'seconds'], 'minute' => ['minute', 'minutes'], 'hour' => ['hour', 'hours'],
            'day' => ['day', 'days'], 'week' => ['week', 'weeks'], 'month' => ['month', 'months'], 'quarter' => ['quarter', 'quarters'], 'year' => ['year', 'years'],
        ],
        'pt' => [
            'bit' => ['bit', 'bits'], 'byte' => ['byte', 'bytes'], 'kilobyte' => ['quilobyte', 'quilobytes'], 'megabyte' => ['megabyte', 'megabytes'], 'gigabyte' => ['gigabyte', 'gigabytes'],
            'meter' => ['metro', 'metros'], 'kilometer' => ['quilômetro', 'quilômetros'], 'mile' => ['milha', 'milhas'], 'gram' => ['grama', 'gramas'], 'kilogram' => ['quilograma', 'quilogramas'],
            'liter' => ['litro', 'litros'], 'millisecond' => ['milissegundo', 'milissegundos'], 'second' => ['segundo', 'segundos'], 'minute' => ['minuto', 'minutos'], 'hour' => ['hora', 'horas'],
            'day' => ['dia', 'dias'], 'week' => ['semana', 'semanas'], 'month' => ['mês', 'meses'], 'quarter' => ['trimestre', 'trimestres'], 'year' => ['ano', 'anos'],
        ],
    ];

    public const SHORT_UNIT_NAMES = [
        'en' => [
            'second' => ['sec.', 'sec.'], 'minute' => ['min.', 'min.'], 'hour' => ['hr.', 'hr.'], 'day' => ['day', 'days'], 'week' => ['wk.', 'wk.'],
            'month' => ['mo.', 'mo.'], 'quarter' => ['qtr.', 'qtrs.'], 'year' => ['yr.', 'yr.'],
        ],
        'pt' => [
            'second' => ['seg.', 'seg.'], 'minute' => ['min.', 'min.'], 'hour' => ['h', 'h'], 'day' => ['dia', 'dias'], 'week' => ['sem.', 'sem.'],
            'month' => ['mês', 'meses'], 'quarter' => ['trim.', 'trim.'], 'year' => ['ano', 'anos'],
        ],
    ];

    public const RELATIVE = [
        'en' => [
            'future' => 'in %s', 'past' => '%s ago',
            'second' => [0 => 'now'], 'minute' => [0 => 'this minute'], 'hour' => [0 => 'this hour'], 'day' => [-1 => 'yesterday', 0 => 'today', 1 => 'tomorrow'],
            'week' => [-1 => 'last week', 0 => 'this week', 1 => 'next week'], 'month' => [-1 => 'last month', 0 => 'this month', 1 => 'next month'],
            'quarter' => [-1 => 'last quarter', 0 => 'this quarter', 1 => 'next quarter'], 'year' => [-1 => 'last year', 0 => 'this year', 1 => 'next year'],
        ],
        'pt' => [
            'future' => 'em %s', 'past' => 'há %s',
            'second' => [0 => 'agora'], 'minute' => [0 => 'este minuto'], 'hour' => [0 => 'esta hora'], 'day' => [-1 => 'ontem', 0 => 'hoje', 1 => 'amanhã'],
            'week' => [-1 => 'semana passada', 0 => 'esta semana', 1 => 'próxima semana'], 'month' => [-1 => 'mês passado', 0 => 'este mês', 1 => 'próximo mês'],
            'quarter' => [-1 => 'último trimestre', 0 => 'este trimestre', 1 => 'próximo trimestre'], 'year' => [-1 => 'ano passado', 0 => 'este ano', 1 => 'próximo ano'],
        ],
    ];

    public const LISTS = [
        'en' => ['conjunction' => ['and', ','], 'disjunction' => ['or', ',']],
        'pt' => ['conjunction' => ['e', ''], 'disjunction' => ['ou', '']],
    ];
}
