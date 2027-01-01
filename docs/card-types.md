# Own kinds of cards

Another plugin of your site can add kinds of cards. It needs a class and a hook callback. The examples belong to a plugin called `local_units`.

## The class

It extends `\quizaccess_warmup\card\base`. This card shows a conversion, such as "1 kWh = 3.6 MJ".

```php
namespace local_units\card;

use MoodleQuickForm;
use quizaccess_warmup\card\base;
use quizaccess_warmup\local\cardview;
use stdClass;

class conversion extends base {
    public static function key(): string {
        return 'local_units_conversion';
    }

    public static function name(): string {
        return get_string('conversion', 'local_units');
    }

    public static function hint(): string {
        return get_string('conversion_hint', 'local_units');
    }

    public static function icon(): string {
        return 'fa-right-left';
    }

    public function template(): string {
        return 'local_units/conversion';
    }

    public function add_fields(MoodleQuickForm $mform): void {
        $mform->addElement('text', 'cfg_line', get_string('conversion', 'local_units'));
        $mform->setType('cfg_line', PARAM_TEXT);
    }

    public function clean(array $config): array {
        return ['line' => self::text($config['line'] ?? '', 200)];
    }

    public function export(stdClass $card, array $config, cardview $view): array {
        return ['content' => $view->rich($card), 'line' => $view->plain($config['line'])];
    }
}
```

| Method | Task |
|:--|:--|
| `key()` | Stored with each card. Lower case, digits and underscores, at most 30 characters. Begin with the name of your plugin |
| `add_fields()` | Fields of the form, each called `cfg_` and the name in the configuration |
| `clean()` | Takes anything and returns only allowed values. It also runs on a restored backup, so trust nothing here |
| `problems()` | Messages for the form, by field |
| `export()` | Data for the template. Use `$view->rich()` for the text of the card and `$view->plain()` for everything typed into own fields |
| `fits_panel()` | `false` if the card cannot be used during an attempt |
| `asks()`, `judge()`, `solution()` | Only for cards with a question. `judge()` returns `null` for an answer that cannot be read |

Never put the right answer into `export()`: it would be in the page before anybody has answered. It belongs into `solution()`.

The template `local_units/conversion` gets this data. Both methods return finished HTML, so it is printed with three braces:

```
{{{content}}}<p>{{{line}}}</p>
```

## The hook

`db/hooks.php` of your plugin:

```php
$callbacks = [
    [
        'hook' => \quizaccess_warmup\hook\card_types::class,
        'callback' => \local_units\hook_callbacks::class . '::card_types',
    ],
];
```

```php
public static function card_types(\quizaccess_warmup\hook\card_types $hook): void {
    $hook->add(\local_units\card\conversion::class);
}
```

If your plugin is removed later, its cards stay in the editor as *Unknown type of card*, and students do not see them.
