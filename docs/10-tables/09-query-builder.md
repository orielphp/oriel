# Query builder

A select filter asks one question. A query builder lets the reader ask their own: pick an attribute, pick a comparison, fill in a value, and add as many of those rules as they need. Rules stack with AND by default, and a rule group joins alternatives with OR, so "name contains api, and either the budget is at least 5000 or the status is planned" is something the reader builds rather than something you anticipated.

The whole query travels in the URL like every other piece of table state, so a query the reader assembled is a link they can share.

## Adding one to a table

A query builder is a filter. Give it the attributes the reader may ask about, and each one brings its own comparisons.

```php
use Oriel\Oriel\Schema\Filters\QueryBuilder;
use Oriel\Oriel\Schema\QueryBuilder\BooleanConstraint;
use Oriel\Oriel\Schema\QueryBuilder\DateConstraint;
use Oriel\Oriel\Schema\QueryBuilder\NumberConstraint;
use Oriel\Oriel\Schema\QueryBuilder\SelectConstraint;
use Oriel\Oriel\Schema\QueryBuilder\TextConstraint;

QueryBuilder::make()
    ->constraints([
        TextConstraint::make('name'),
        NumberConstraint::make('budget')->integer()->nullable(),
        BooleanConstraint::make('is_featured'),
        DateConstraint::make('due_date')->nullable(),
        SelectConstraint::make('status')->options([
            'planned' => 'Planned',
            'active' => 'Active',
        ]),
    ])
```

`make()` needs no name; it defaults to `queryBuilder`. Pass one when a table carries more than one.

## The attributes a reader can ask about

Each constraint is one attribute plus the comparisons that make sense for it. A constraint's name is also the column it filters, unless you say otherwise with `attribute()`.

```php
use Oriel\Oriel\Schema\QueryBuilder\TextConstraint;

TextConstraint::make('title')
    ->attribute('headline')
    ->label('Headline')
```

| Constraint | Comparisons it offers |
| --- | --- |
| `TextConstraint` | contains, starts with, ends with, equals |
| `NumberConstraint` | is minimum, is maximum, equals |
| `BooleanConstraint` | is true |
| `DateConstraint` | is after, is before, is date, is month, is year |
| `SelectConstraint` | is |

Every comparison also reads backwards. "Contains" and "does not contain" are one choice in the reader's list, not two rules, so a negation costs nothing to express.

`nullable()` adds "is filled" and "is blank" to a constraint whose column can be null. Leave it off and those comparisons are neither offered nor accepted.

```php
use Oriel\Oriel\Schema\QueryBuilder\DateConstraint;

DateConstraint::make('due_date')->nullable()
```

`NumberConstraint::integer()` keeps the value whole, and `SelectConstraint::options()` takes the same value-to-label map every other choice field takes. `SelectConstraint::multiple()` lets a rule name several values at once, which matches any of them.

```php
use Oriel\Oriel\Schema\QueryBuilder\SelectConstraint;

SelectConstraint::make('status')
    ->options(['planned' => 'Planned', 'active' => 'Active'])
    ->multiple()
```

If a constraint offers more comparisons than you want, name the ones to keep. They appear in the order you list them.

```php
use Oriel\Oriel\Schema\QueryBuilder\TextConstraint;

TextConstraint::make('name')->operators(['equals', 'contains'])
```

## Bounding what a reader can build

A query builder carries limits by default: at most 25 rules, nested at most 3 levels deep. Raise or lower them per table.

```php
use Oriel\Oriel\Schema\Filters\QueryBuilder;
use Oriel\Oriel\Schema\QueryBuilder\TextConstraint;

QueryBuilder::make()
    ->constraints([TextConstraint::make('name')])
    ->maxRules(50)
    ->maxNestingDepth(2)
```

`maxNestingDepth(1)` allows no OR groups at all: the top-level list of rules is level one.

These are limits on what the server will accept, not only on what the interface offers. That distinction is the subject of the next section.

## What the server trusts, and what it does not

This is worth reading once even if you never change a default, because a query builder is the only filter where the reader composes the query rather than choosing from what you offered.

**The reader never names a column.** A rule names one of your constraints, and the constraint names the column. Nothing the client sends reaches a column position, and the column names do not appear on the page at all: a constraint serializes its label and its comparisons, never its `attribute()`. A reader inspecting the page source learns the labels you chose and nothing about your schema.

**A query the server does not recognise is refused, not trimmed.** If a rule names a constraint you did not declare, or a comparison that constraint does not offer, or carries a setting that comparison does not take, or a value that does not fit, the whole query is rejected with a 422 and nothing is applied.

Refusing the whole thing rather than dropping the bad rule is deliberate, and it is the reason this section exists. Dropping one rule from a list of ANDs makes the result **wider**, not narrower: the reader asked for four conditions, three were applied, and more rows came back than they asked for. Nothing in the response says so. That is the failure mode worth being strict about, so a query is either the one the reader composed or no query at all.

**Values are checked against what you declared.** A select rule may only name a value from that constraint's `options()`. A number rule marked `integer()` will not accept a fraction. A date must be a real `Y-m-d`. Text values have their `LIKE` wildcards escaped, so a reader typing `%` searches for a percent sign rather than matching every row.

You do not have to do anything to get any of this. There is no unchecked path: the same validation runs whether the query arrives through `QueryBuilder::make()` or through the composable form below.

## Composing one by hand

`QueryBuilder::make()` is a filter that builds a rule tree for you. When you want the tree inside a filter you are writing yourself, use the field directly and apply the tree in your own `query()` closure.

```php
use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Schema\Components\Fields\RuleBuilder;
use Oriel\Oriel\Schema\Filters\Filter;
use Oriel\Oriel\Schema\QueryBuilder\RuleTree;
use Oriel\Oriel\Schema\QueryBuilder\TextConstraint;

Filter::make('advanced')
    ->schema([
        RuleBuilder::make('rules')->constraints([
            TextConstraint::make('name'),
        ]),
    ])
    ->query(fn (Builder $query, array $data): Builder => ($data['rules'] ?? null) instanceof RuleTree
        ? $data['rules']->apply($query)
        : $query)
```

The value you receive is a `RuleTree` that has already been through every check in the previous section, so by the time your closure runs there is nothing left to validate. Call `apply()` to add it to the query, or read it and do something else with it.

Both surfaces compile through the same code. There is no second, looser path.

## Giving a constraint an icon

Each attribute can carry an icon, shown beside its name in the picker and again on the rule once it is added.

```php
use Oriel\Oriel\Schema\QueryBuilder\TextConstraint;

TextConstraint::make('name')->icon('type')
```

Icons are opt-in and come from the renderer's icon registry. The names that ship for this are `type` (text), `hash` (numbers), `calendar` (dates), `chevrons-up-down` (a choice list) and `circle-check` (a yes or no), and a host can register more. Leave `icon()` off and the attribute shows its label alone, which reads perfectly well for a short list.

## What the reader does

The interface is a list of rules, and the reader builds it a rule at a time.

**Add rule** opens a list of the attributes you declared. Picking one adds a rule with the first comparison already selected, so a rule is one click away from being useful. The comparison is a dropdown holding both directions of every comparison the attribute offers, which is why "does not contain" costs a reader nothing extra: it sits in the same list as "contains" rather than behind a separate negate control.

Whatever the comparison needs appears beside it, and only then. "Is filled" needs nothing, so it shows nothing. "Is month" shows a month list. "Is after" shows a date field.

**Add rule group** adds an OR group: two slots side by side, each holding its own list of rules, joined by OR. Rules inside one slot are joined by AND, so "name contains api, and either the budget is at least 5000 or the status is planned" is two top-level rules where the second is a group. Groups can hold groups, up to the nesting limit, and each one is labelled with its position ("Rule group 2.1") so a deep query stays readable.

Nothing is applied while any of this is happening. The reader presses **Apply**, and that single press is the only request the whole session makes.

## Unfinished rules

A rule whose value is still empty is not part of the query, and the reader is told so rather than left to work it out. The rule itself is marked as incomplete, and a line above Apply counts them: "2 incomplete rules are not applied."

This matters more than it looks. An unfinished rule that quietly did nothing would give the reader more rows than they thought they had asked for, with nothing on screen saying why, which is the same failure the server refuses on the previous section's reasoning. So the rule stays where the reader put it, keeps whatever they have typed, and simply says it is not in play yet. Filling the value in clears both marks and the next Apply includes it.

## Applying and clearing

A query builder follows the same rules as every other filter. Building a query does not run it: the reader presses Apply, which is what keeps a half-finished rule from firing a request per keystroke.

The applied query shows above the table as one chip per top-level rule, each describing that rule in words ("Query builder: Name contains api"). Clearing one chip removes that rule and leaves the rest applied. A rule inside an OR group is described as part of its group's chip, and is removed by editing the group rather than from the chip row.

The whole query lives in the URL, so a reader who has built something worth keeping can bookmark it or send it to someone, and it opens with every rule back in the editor, ready to be adjusted.

## What is not here yet

Filtering across a relationship (`posts` having at least three rows, or an author selected by name) is the next slice and is not in this one. A dotted `attribute('author.name')` is refused at construction rather than quietly treated as a column name, so you will hear about it immediately rather than through a confusing SQL error.

Relative dates ("in the last 7 days") are also filed: the date comparisons here take a specific date. Number comparisons across a relationship's aggregate (sum, average) are filed with the relationship work, since they only mean something there.
