# Handle Forms

A form in Phem submits to a handler, like any other event. You can read its fields as a typed object, bind them to state, or hand the request to a Symfony form. For the events themselves, see [Handle events](events.md).

## Map a Form to an Object

Add `#[MapForm]` to a handler parameter to get the form's fields as an object. The Serializer fills the properties with their types, and the Validator checks the `#[Assert]` constraints:

```php
final class ClosedDates
{
    #[Assert\NotNull(message: 'Choose the first day.')]
    public ?\DateTimeImmutable $from = null;

    public ?\DateTimeImmutable $to = null;

    #[Assert\Positive]
    public int $guests = 1;
}
```

```php
use Phem\Attribute\{Component, MapForm, State};
use Phem\Validation;

#[Component]
final class ClosedDays
{
    #[State] public Validation $validation;

    public function __construct(
        private readonly Calendar $calendar,
    ) {
    }

    public function addClosed(#[MapForm] ClosedDates $dates): void
    {
        $this->calendar->close($dates->from, $dates->to ?? $dates->from, $dates->guests);
    }

    public function render(): Node
    {
        return (
            <form onSubmit={{ addClosed }}>
                <input type="date" name="from" />
                {% if validation.hasError('from') %}
                    <p id="from-error">{{ validation.error('from') }}</p>
                {% endif %}
                <input type="date" name="to" />
                <input name="guests" />
                {% if validation.hasError('guests') %}
                    <p id="guests-error">{{ validation.error('guests') }}</p>
                {% endif %}
                <button type="submit">Add</button>
            </form>
        );
    }
}
```

When the object isn't valid, the handler doesn't run. A submit with no first day and `0` guests renders the errors:

```html
<input type="date" name="from">
<p id="from-error">Choose the first day.</p>
<input type="date" name="to">
<input name="guests">
<p id="guests-error">This value should be positive.</p>
```

The errors go to the component's `Validation` property, keyed by property path (`from`, or `line.qty` for a nested object). Each submit replaces the previous errors. Without a `Validation` property, the first error shows as an error toast instead.

The Serializer converts the strings to `int`, `float`, `bool`, dates and backed enums, and ignores fields the object doesn't have. A value that doesn't fit its type gets the error "This value is not valid.", and an empty field gives `null`, so make properties that can be empty nullable. Dates accept the format of every date input type (`2026-12-24`, `2026-12-24T09:30`, `2026-12`, `2026-W52`). To accept only one, set `serializationContext: ['datetime_format' => 'Y-m-d']` or put `#[Context]` on the property.

> [!WARNING]
> Map to a class made for the form (a DTO), not to an entity. The Serializer sets every writable property from the request, and the browser can send any field: with `#[MapForm] Product $product`, a request with `price=0` changes the price even if the form has no price field. Copy the DTO's values to the entity in the handler.

To map only the fields under a prefix, use `name`: `<input name="dates[from]" />` maps to `#[MapForm(name: 'dates')] ClosedDates $dates`, and its error field is `dates.from`. Pass validation groups with `validationGroups`:

```php
public function addClosed(#[MapForm(name: 'dates', validationGroups: ['closed'])] ClosedDates $dates): void
```

A few more things to know:

- Mapping and validation run before a `#[Transactional]` handler opens its transaction.
- The handler can take other parameters too. A closure in `render()` works: `fn (#[MapForm] ClosedDates $dates, Event $e) => ...`.
- A markup call can't pass a value to a `#[MapForm]` parameter. Put the call's parameters first: `addClosedFor(string $side, #[MapForm] ClosedDates $dates)` with `onSubmit={{ addClosedFor('front') }}`.
- These errors don't stop a `#[Validated]` handler, since they aren't errors of `#[State]` properties.

`#[MapForm]` needs `symfony/serializer` with PropertyInfo, and `symfony/validator` for constraints. The Symfony payload attributes (`#[MapRequestPayload]`, `#[MapQueryString]` and `#[MapUploadedFile]`) only work in a controller: on a handler parameter, Phem throws an exception that names the Phem attribute to use. For files, see [Map the Files to a Parameter](#map-the-files-to-a-parameter). For the detail of an `onCall` event, use `#[MapDetail]` (see [Map the Detail to an Object](events.md#map-the-detail-to-an-object)).

## Bind a Field to State Without a Handler

A field that only copies its value into state doesn't need a handler. Add `phem:bind` to link it to a `#[State]` property:

```php
#[Component]
final class ScientistSearch
{
    #[State] public string $query = '';
    #[State] public bool $activeOnly = false;

    public function search(): void
    {
        // $this->query and $this->activeOnly hold the field values.
    }

    public function render(): Node
    {
        return (
            <form onSubmit={{ search }}>
                <input phem:bind={{ query }} />
                <input type="checkbox" phem:bind={{ activeOnly }} />
                <button type="submit">Search</button>
            </form>
        );
    }
}
```

The field shows the property's value. Typing sends no request: the next event on the page carries the new value, and the server sets the property before the handler runs. Phem writes the `value`, `checked` or `selected` attribute for you, so don't write them yourself.

The browser can send any value in a bound field. As with all state, don't base a security decision on it.

### Send Each Change to the Server

Add `phem:live` to send each change right away:

```php
<input phem:bind={{ name }} phem:live />
<p>{{ name ? 'Hello, ' ~ name ~ '!' : 'Type your name.' }}</p>
```

### Match the Property Type to the Field

The property type must accept the field's value, or `phemc` reports E033:

| Field | Property type |
|---|---|
| `<input>`, `<textarea>`, `<select>`, a radio button | `string`, `int`, `float`, a backed enum, or a date |
| `<input type="checkbox">` | `bool`, or `array` for a group of checkboxes |
| `<select multiple>` | `array` |

A value that doesn't fit, like `"abc"` for an `int`, leaves the property unchanged. A date property (`?\DateTimeImmutable`) uses the format of the input's `type` (`date`, `datetime-local`, `time`, `month` or `week`) and needs `symfony/serializer`.

### Bind a Key of an Array

Use a path to bind one key of an `array` property: `phem:bind={{ filters.status }}`, or `phem:bind={{ rows[i].name }}` in a loop. The key must already exist.

### Bind a Property of a Draft Object

Use a path to bind a property of an object in state (see [Keep a draft object in the state](components.md#keep-a-draft-object-in-the-state)):

```php
#[State, Assert\Valid] public ProductDraft $draft;

// In render():
<input phem:bind={{ draft.name }} />
<input type="date" phem:bind={{ draft.availableFrom }} />
<input phem:bind={{ draft.address.city }} />
```

The path sets a public, non-`readonly` property with its type. `phemc` can't see the draft's class, so a missing property is an error at render time. You can't bind a path into an enum (bind the enum itself), or into an object in an `array` property of the component: keep the list in a draft instead.

A path also goes into the items of a list in a draft (see [Keep a list of objects in a draft](components.md#keep-a-list-of-objects-in-a-draft)). Loop over the list and bind each item by its index:

```php
#[Component]
final class OrderForm
{
    #[State, Assert\Valid] public OrderDraft $draft;

    #[State] public Validation $validation;

    public function mount(): void
    {
        $this->draft = new OrderDraft();
    }

    public function addLine(): void
    {
        $this->draft->lines[] = new LineDraft();
    }

    public function removeLine(int $i): void
    {
        array_splice($this->draft->lines, $i, 1);
        $this->validation = $this->validation->without('draft.lines');
    }

    #[Validated]
    public function save(): void
    {
        // $this->draft->lines is a list of LineDraft objects here.
    }

    public function render(): Node
    {
        return (
            <form onSubmit={{ save }}>
                <input phem:bind={{ draft.customer }} />
                <p phem:error={{ draft.customer }} />
                {% for i, line in draft.lines %}
                    <fieldset key={{ i }}>
                        <input phem:bind={{ draft.lines[i].product }} />
                        <p phem:error={{ draft.lines[i].product }} />
                        <input type="number" phem:bind={{ draft.lines[i].qty }} />
                        <p phem:error={{ draft.lines[i].qty }} />
                        <button type="button" onClick={{ removeLine(i) }}>Remove</button>
                    </fieldset>
                {% endfor %}
                <button type="button" onClick={{ addLine }}>Add a line</button>
                <button type="submit">Save</button>
            </form>
        );
    }
}
```

The field of an item is named by its path, like `draft.lines.0.qty`, and its error gets an id from that path. When the user sets the first quantity to `0`, the line renders as:

```html
<fieldset data-phem-key="0">
    <input data-phem-bind="phem45a372830427.draft[&quot;lines&quot;][0][&quot;product&quot;]" value="">
    <input type="number" data-phem-bind="phem45a372830427.draft[&quot;lines&quot;][0][&quot;qty&quot;]" value="0" aria-invalid="true" aria-describedby="phem45a372830427-draft-lines-0-qty-error">
    <p id="phem45a372830427-draft-lines-0-qty-error">Give a quantity above 0.</p>
    <button type="button" data-phem-on-click="phem45a372830427.9912d3d4516d">Remove</button>
</fieldset>
```

The touched fields and the errors follow the index, not the item. When `removeLine(0)` removes the first line, the second line moves to index 0, and it would get the touched fields and the errors of the removed line. `without('draft.lines')` drops the touched fields and the errors of `draft.lines` and of every field under it, so the remaining lines show no error until the user changes them again. The other fields, like `draft.customer`, keep theirs. The path works in the dotted form and in the form of the template, so `without('draft.lines[0]')` is the same as `without('draft.lines.0')`.

There are two exceptions, where the lines that remain are validated again right away and show their own errors. After a submit to a `#[Validated]` handler, every field counts as touched. And if a handler touched a parent of the path, like `touch('draft')`, that parent stays touched and covers every field under it.

### Bind a Parent Property From a Child Component

A child component can bind a property of its parent. Declare a `Phem\Bound` prop, bind it inside the child, and put `phem:bind` on the child's tag:

```php
#[Component]
function TextField(Bound $value, string $label): Node
{
    return (
        <label>
            {{ label }}
            <input phem:bind={{ value }} phem:live />
        </label>
    );
}

// In the parent:
<TextField phem:bind={{ query }} label="Search" />
```

For a UI kit field that must also work unbound, make the prop optional: `?Bound $value = null`. Without `phem:bind` on the tag, the prop is `null` and the field is a plain field: it keeps its `name` and other attributes, so a form submit still sends it. Give it a `value` (or `checked`) next to `phem:bind` as a default, and it renders only when the field isn't bound:

```php
#[Component]
function TextInput(?Bound $value = null, string $defaultValue = ''): Node
{
    return <input phem:bind={{ value }} value={{ defaultValue }} />;
}

<TextInput defaultValue="Ada" />        // <input value="Ada">
<TextInput phem:bind={{ name }} />      // <input data-phem-bind="<fiber>.name" value="Grace">
```

A `<textarea>` has no `value` attribute, so its default is the text between its tags:

```php
#[Component]
function TextArea(?Bound $value = null, string $defaultValue = ''): Node
{
    return <textarea phem:bind={{ value }}>{{ defaultValue }}</textarea>;
}

<TextArea defaultValue="Hello" />       // the text is "Hello"
<TextArea phem:bind={{ bio }} />        // the text is the value of $bio
```

Don't put spaces or line breaks around the text: a textarea shows them. In the rendered HTML, a bound `<textarea>` does start with a line break. HTML ignores that one, and it keeps the first line of a value that begins with an empty line.

On any other bound field, `value`, `checked` and the text of a `<textarea>` are error E033.

A bound `<input type="hidden">`, like the value of a custom radio group, also gets `data-phem-value` with the server's value. A script can change the field, and if the server rejects the new value, the field gets the server's value back.

## Handle a Symfony Form

A handler's `Request` holds the form fields as POST data, so a Symfony form reads them with `handleRequest()`. Keep the form in a property, so `render()` shows the errors after a failed submit:

```php
private ?FormInterface $form = null {
    get => $this->form ??= $this->forms->create(ScientistType::class);
}

public function add(Request $request): void
{
    $this->form->handleRequest($request);

    if ($this->form->isSubmitted() && $this->form->isValid()) {
        // $this->form->getData()
    }
}

public function render(): Node
{
    $view = $this->form->createView();

    return (
        <form onSubmit={{ add }}>
            {{ form_widget(view.name) }}
            {{ form_errors(view.name) }}
            <button type="submit">Add</button>
        </form>
    );
}
```

The `get` hook (a PHP 8.4 property hook) creates a fresh form when no handler created one.

## Accept File Uploads

A form's files go with its submit event. The handler gets each one as a Symfony `UploadedFile`, in `$e->files` and in the `Request`, so a `FileType` field works as in a regular POST:

```php
public function add(Request $request): void
{
    $form = $this->forms->create(ScientistType::class)->handleRequest($request);

    if ($form->isSubmitted() && $form->isValid()) {
        $photo = $form->get('photo')->getData();
        $photo?->move($this->photoDir, $photo->guessExtension() ?? 'bin');
    }
}
```

PHP deletes the uploaded file at the end of the request, so move it in the handler. Check its size and type with `#[Assert\File]`.

The files stay in the input after the submit, so a form with a validation error keeps them. Once you've stored them, call `$reply->clearFiles()` to empty the input (see [Reply to the browser](events.md#reply-to-the-browser)).

### Map the Files to a Parameter

Add `#[MapUploadedFile]` to a handler parameter, and the handler gets the files of the input with the parameter's name, already validated:

```php
<?phem

namespace App\Ui\Gallery;

use App\Gallery\Photos;
use Phem\Attribute\{Component, MapUploadedFile, State};
use Phem\{Node, Reply, Validation};
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;

#[Component]
final class GalleryUpload
{
    #[State] public Validation $validation;

    #[State] public int $stored = 0;

    public function __construct(private readonly Photos $photos)
    {
    }

    /**
     * @param list<UploadedFile> $files
     */
    public function upload(
        #[MapUploadedFile([new Assert\File(maxSize: '5M', mimeTypes: ['image/png', 'application/pdf'])])]
        array $files,
        Reply $reply,
    ): void {
        foreach ($files as $file) {
            $this->photos->store($file);
        }

        $this->stored += \count($files);
        $reply->clearFiles();
    }

    public function render(): Node
    {
        return (
            <form onSubmit={{ upload }}>
                <input type="file" name="files[]" multiple />
                {% if validation.hasError('files') %}
                    <p id="files-error">{{ validation.error('files') }}</p>
                {% endif %}
                <button type="submit">Upload</button>
                <p>{{ stored }} files stored</p>
            </form>
        );
    }
}
```

The constraints run on each file. When the user submits a 6 MB file, the handler doesn't run, the error goes to the `Validation` property, and the file stays in the input:

```html
<form>
    <input type="file" name="files[]" multiple>
    <p id="files-error">The file is too large (6 MB). Allowed maximum size is 5 MB.</p>
    <button type="submit">Upload</button>
    <p>0 files stored</p>
</form>
```

The next valid submit removes the error. Without a `Validation` property, the first error shows as an error toast. A handler with `#[MapForm]` and `#[MapUploadedFile]` shows the errors of both after one submit.

The parameter's type decides what it gets:

- An `array` gets the list of files, flattened. It's empty when the user picked no file.
- An `UploadedFile` (or a parent class, like `File`) gets one file. With no file, a nullable parameter or one with a default value gets that value, and a required one gets the error "This value should not be blank.". More than one file is an error too.

Any other type throws an exception: `iterable`, `mixed`, a union, or no type at all. So does a variadic parameter; use `array $images` instead of `UploadedFile ...$images`.

Pass `name` when the input's name isn't the parameter's name. Brackets follow the nested name, and the error goes on the field with dots:

```php
// <input type="file" name="avatar" />
public function save(#[MapUploadedFile(new Assert\Image(maxSize: '2M'), name: 'avatar')] ?UploadedFile $photo): void

// <input type="file" name="doc[file]" />, with its error on `doc.file`
public function attach(#[MapUploadedFile(name: 'doc[file]')] UploadedFile $file): void
```

For `onDrop` and `onPaste`, the parameter gets all the dropped or pasted files, since they don't come from an input. A `name` there only names the field of the error.

With no constraints, Phem doesn't validate the files. Add `new Assert\File()` to reject an upload that failed, such as a file over PHP's `upload_max_filesize`. Constraints need `symfony/validator`.

Use `Phem\Attribute\MapUploadedFile`, not the Symfony `#[MapUploadedFile]`: the Symfony one only works in a controller, and Phem throws an exception when a handler uses it. Like `#[MapForm]`, the mapping runs before a `#[Transactional]` handler opens its transaction, and a markup call can't pass a value to the parameter.

### Accept Dropped and Pasted Files

A drop zone or a paste doesn't need a form. Pass the handler to `onDrop` or `onPaste`, and it gets the files as a list in `$e->files`:

```html
<div onDrop={{ add }}>Drop the photos here</div>
<textarea onPaste={{ add }}></textarea>
```

See [Respond to a drop, a paste or a right-click](events.md#respond-to-a-drop-a-paste-or-a-right-click).

### Show the Upload Progress

Pass the handler to `phem:progress`:

```html
<form onSubmit={{ save }}>
    <input type="file" name="photos[]" multiple />
    <progress phem:progress={{ save }} max="100"></progress>
    <button type="submit">Upload</button>
</form>
```

The element shows only while the files upload. Its `--phem-progress` CSS property goes from 0 to 1, so any element can display it: `width: calc(var(--phem-progress) * 100%)`. For each file's progress, listen for `phem:upload-progress` on the form.

### Show a Preview of the Images

The `phem-image-input` controller previews the selected images before the upload. [Enable it](controllers.md#enable-the-controllers) and wrap the file input:

```php
<form onSubmit={{ save }}>
    <div data-controller="phem-image-input" data-phem-image-input-preview-class="h-20 w-20 rounded object-cover">
        <input type="file" name="photos[]" multiple accept="image/*" data-phem-image-input-target="input" />
        <div className="flex gap-2" data-phem-image-input-target="preview"></div>
    </div>
    <button type="submit">Upload</button>
</form>
```

After the user picks two photos, the preview gets an `<img>` for each, with the file name as `alt`. A `preview` target that is itself an `<img>`, like a new avatar, shows the first image, and goes back to its own `src` when there's no file:

```php
<img src={{ user.avatarUrl }} alt="" data-phem-image-input-target="preview" />
```

The previews survive morphs, and go away when the handler calls `$reply->clearFiles()`. See [Select images with a preview](controllers.md#select-images-with-a-preview).

### Make the Images Smaller Before the Upload

A phone photo can be 12 MB. Give `phem-image-input` a maximum size, and the browser shrinks larger images before the submit:

```php
<div data-controller="phem-image-input"
     data-phem-image-input-max-width-value="1600"
     data-phem-image-input-max-height-value="1600"
     data-phem-image-input-type-value="image/webp"
     data-phem-image-input-quality-value="0.8">
    <input type="file" name="photo" accept="image/*" data-phem-image-input-target="input" />
</div>
```

A `4032×3024` `IMG_0042.jpeg` reaches the handler as a `1600×1200` `IMG_0042.webp`. The handler doesn't change:

```php
public function save(Event $e): void
{
    $photo = $e->files['photo'];
    $photo->move($this->photoDir, uniqid().'.'.$photo->guessExtension());
}
```

Only JPEG, PNG and WebP images are resized, keeping their ratio and EXIF orientation. `type` sets the new media type (by default the image keeps its type), and `quality` goes from `0` to `1` (`0.85` by default). While the browser works, the controller element has `data-resizing`, and a submit waits for it. When it's done, the controller dispatches `phem-image-input:resized` with the new `files`.

The user's browser makes these files, so check them on the server with `#[Assert\Image]`.

### Upload a Large File in Chunks

PHP refuses a body larger than `post_max_size` (8 MB by default), and a large upload starts over after a network error. Add `data-phem-upload="chunked"` to the file input, and the browser sends the file in chunks before the event. The handler still gets an `UploadedFile`:

```php
#[Component]
final class VideoForm
{
    #[State] public ?string $saved = null;

    public function save(Event $e, Reply $reply): void
    {
        $video = $e->files['video'];
        $video->move($this->videoDir, $name = uniqid().'.mp4');
        $this->saved = $name;
        $reply->clearFiles();
    }

    public function render(): Node
    {
        return (
            <form onSubmit={{ save }}>
                <input type="file" name="video" accept="video/*" data-phem-upload="chunked" />
                <progress phem:progress={{ save }} max="100"></progress>
                <button type="submit">Upload</button>
            </form>
        );
    }
}
```

The chunks go to the page's URL, so the page's access rules apply. After a network error, a `502` or a `503`, the browser retries the chunk with the event retry settings (see [An event fails on an unstable network](failed-events.md#an-event-fails-on-an-unstable-network)), and waits while offline. If the user picks the same file again after a reload, the upload resumes where it stopped (this needs HTTPS or `localhost`).

`$reply->clearFiles()`, `phem:progress` and `phem:upload-progress` work as for other files. On an `onDrop` or `onPaste` element, `data-phem-upload` sends dropped and pasted files the same way. A Symfony `FileType` field gets the file like a regular upload. Move the file in the handler: an upload with no event is deleted after 24 hours.

The server keeps the chunks in `upload_dir` until the event, so all the app's servers must share that directory. These options control the size and limits:

```yaml
# config/packages/phem.yaml
phem:
    max_upload_size: 1073741824      # 1 GiB, the maximum size of the files of one event
    upload_chunk_size: 5242880       # 5 MiB (default 2 MiB), keep it under post_max_size
    upload_dir: '%kernel.project_dir%/var/phem_uploads'
    upload_dir_max_size: 10737418240 # 10 GiB (default 1 GiB), each upload counts at least one chunk
    upload_dir_max_files: 5000       # default 1000
```

A new upload over a limit gets a `507` with `Retry-After: 60`, and its event fails. The size limit counts the bytes already on the disk, so several large uploads can start at the same time. Each chunk checks the limit again: a chunk that would go over it gets a `507` too, and its event fails.

These limits are shared by every visitor, so one client that starts many uploads can fill them for everyone. On a public page, also limit how many uploads each client IP can start. Configure a limiter (it needs `symfony/rate-limiter`) and give its name to `upload_rate_limiter`:

```yaml
# config/packages/rate_limiter.yaml
framework:
    rate_limiter:
        phem_uploads:
            policy: sliding_window
            limit: 20
            interval: '10 minutes'
```

```yaml
# config/packages/phem.yaml
phem:
    upload_rate_limiter: phem_uploads
```

Only the start of an upload counts, not each chunk, so a large file doesn't use up the limit. A start over the limit gets a `429`, and its event fails.

### Upload a File to a Storage, Such as S3

With `data-phem-upload="direct"`, the browser sends the file straight to a storage, without going through your server. Implement `Phem\Upload\DirectUploader` to give the upload URL, for example a presigned S3 `PUT` URL. Autoconfiguration finds the service by its interface:

```php
use Aws\S3\S3Client;
use Phem\Upload\DirectUpload;
use Phem\Upload\DirectUploader;

final class S3Uploader implements DirectUploader
{
    public function __construct(private readonly S3Client $s3)
    {
    }

    public function prepare(string $name, string $type, int $size): DirectUpload
    {
        // A key of the server: the name comes from the user.
        $key = 'uploads/'.bin2hex(random_bytes(16));
        $command = $this->s3->getCommand('PutObject', ['Bucket' => 'my-bucket', 'Key' => $key, 'ContentType' => $type, 'ContentLength' => $size]);
        $url = (string) $this->s3->createPresignedRequest($command, '+15 minutes')->getUri();

        return new DirectUpload($url, $key, ['Content-Type' => $type]);
    }
}
```

The handler gets a `Phem\Upload\DirectFile` in `$e->files`, with its `key`, `name`, `type` and `size`:

```php
<input type="file" name="photos[]" multiple data-phem-upload="direct" />
```

```php
public function save(Event $e): void
{
    foreach ($e->files['photos'] as $photo) {
        // A DirectFile: the file is in the bucket.
        $this->photos->add($photo->key, $photo->name);
    }
}
```

The browser sends the file with the `DirectUpload`'s `method` (`PUT` by default) and `headers`, so set the bucket's CORS rules to accept your app's origin. The server signs the key, but the name, type and size come from the browser, so check the object in the storage before you keep it.

A `DirectFile` is only in `$e->files`, not in the `Request`, so a Symfony form doesn't see it. Without a `DirectUploader` service, the upload gets a `400`. With more than one, alias the right one with `#[AsAlias(DirectUploader::class)]`.

### Limit the Upload Size

`max_upload_size` sets the maximum total size, in bytes, of the files in one event. The default is 8 MiB, and `0` turns the limit off. Over the limit, the server returns `413` and the handler doesn't run. It also applies to each `data-phem-upload` file when its upload starts:

```yaml
# config/packages/phem.yaml
phem:
    max_upload_size: 20971520 # 20 MiB
```

PHP's limits apply too. A body over `post_max_size` gets a `413`, and a file over `upload_max_filesize` reaches the handler with an upload error, so check `$file->isValid()`.

## Validate a Form While the User Types

To show field errors before the submit, put Symfony constraints on the `#[State]` properties and add a `#[State]` property of type `Phem\Validation`. Phem fills it for you:

```php
use Phem\Attribute\{Component, State, Validated};
use Phem\Validation;
use Symfony\Component\Validator\Constraints as Assert;

#[Component]
final class SignupForm
{
    #[State, Assert\NotBlank, Assert\Email]
    public string $email = '';

    #[State, Assert\Length(min: 8)]
    public string $password = '';

    #[State] public Validation $validation;

    #[Validated]
    public function save(): void
    {
        $this->accounts->open($this->email, $this->password);
        $this->validation = new Validation();
    }

    public function render(): Node
    {
        return (
            <form onSubmit={{ save }}>
                <input type="email" phem:bind={{ email }} phem:live phem:debounce={{ 'blur' }} />
                <p phem:error={{ email }} className="error" />
                <input type="password" phem:bind={{ password }} phem:live phem:debounce={{ 'blur' }} />
                <p phem:error={{ password }} className="error" />
                <button type="submit">Sign up</button>
            </form>
        );
    }
}
```

When the user changes a field, Phem validates the component and shows errors only for the fields they've touched, so the rest of the form stays clean. `#[Validated]` on the submit handler touches every field: if there are errors, the handler doesn't run and the form shows all of them. After a save, set `new Validation()` to start over.

A field's name is its `phem:bind` path, like `address.city`, or `draft.lines.0.qty` for an item of a list. For a draft object, put `#[Assert\Valid]` on the property, and its errors use the bound paths, like `draft.name`. A class constraint's error is `validation.error('')`. To validate other groups, use `#[Validated(groups: ['draft'])]`; live validation keeps those groups until you set a new `Validation`. `#[Validated]` also works on a closure in `render()`: `#[Validated] fn () => $this->save()`.

Install `symfony/validator`. `phemc` reports E058 for `#[Validated]` in a component with no `Validation` property. The [Validation reference](#validation-reference) lists every method.

### Show the Error of a Bound Field

Put `phem:error` with the field's property on the element for the message. It renders only when the field has an error, and Phem fills in the message and links it to the field:

```php
<input name="email" phem:bind={{ email }} phem:live
       className="border border-line aria-invalid:border-danger" />
<p phem:error={{ email }} className="error" />
```

When the email has an error, the HTML is:

```html
<input name="email" class="border border-line aria-invalid:border-danger" data-phem-live="" data-phem-bind="phem45a372830427.email" value="ada" aria-invalid="true" aria-describedby="phem45a372830427-email-error">
<p class="error" id="phem45a372830427-email-error">This value is not a valid email address.</p>
```

The field gets `aria-invalid="true"` to style against, and `aria-describedby` pointing at the message, so a screen reader reads the error on focus. Phem generates the id, unique in the page, and appends it to any `aria-describedby` you already set (such as a help text). Don't write `aria-invalid` yourself, and don't give the `phem:error` element an `id` or content. The component needs a `Validation` property, or `phemc` reports E061.

`phem:error` also works on a component's tag. The component gets the id in its `id` prop and the message in `children`:

```php
#[Component]
function FieldError(string $id, ?Html $children = null): Node
{
    return <span id={{ id }} className="text-sm text-danger">{{ children }}</span>;
}
```

```php
<input name="name" phem:bind={{ name }} />
<FieldError phem:error={{ name }} />
```

In a child with a `Bound` prop (see [Bind a parent property from a child component](#bind-a-parent-property-from-a-child-component)), use the prop: `<p phem:error={{ value }} />` shows the error of the parent's property.

To also validate in the browser, wrap the field in a `phem-field` controller (see [Validate a field in the browser](controllers.md#validate-a-field-in-the-browser)) and give the `phem:error` element the `error` target.

`phem:error` isn't the same as the `phem:error` browser event (see [Errors and limits](failed-events.md)).

### Add an Error From a Handler

Some checks don't fit a constraint, like a name that's already taken. Add the error with `withError()`. `Validation` is immutable, so assign the result:

```php
#[Validated]
public function add(): void
{
    if (null !== $this->categories->findByName(trim($this->name))) {
        $this->validation = $this->validation->withError('name', 'This name is taken.');

        return;
    }

    $this->categories->add(new Category(trim($this->name)));
    $this->name = '';
    $this->validation = new Validation();
}

public function render(): Node
{
    return (
        <form onSubmit={{ add }}>
            <input name="name" phem:bind={{ name }} phem:live />
            <p phem:error={{ name }} className="error" />
            <button type="submit">Add</button>
        </form>
    );
}
```

The error shows like a constraint error, and takes precedence over one on the same field. It stays across other events until the user changes the field, the next submit runs, or you set `new Validation()`. An error on the whole component (`''`) stays until the next submit.

## Validate a Symfony Form While the User Types

A Symfony form keeps its values in the page, not in state. Give the form an `onChange` handler that submits it, and Phem shows errors only for the fields the user touched. The `$form` property is the one from [Handle a Symfony form](#handle-a-symfony-form):

```php
public function validate(Request $request): void
{
    $this->form->handleRequest($request);
}

public function save(Request $request): void
{
    $this->form->handleRequest($request);

    if (!$this->form->isSubmitted() || !$this->form->isValid()) {
        return;
    }

    // $this->form->getData()
    $this->form = null; // the next render creates a new, empty form
}

public function render(): Node
{
    $view = $this->form->createView();

    return (
        <form onChange={{ validate }} onSubmit={{ save }} novalidate>
            {{ form_row(view.email) }}
            {{ form_row(view.password) }}
            <button type="submit">Save</button>
        </form>
    );
}
```

A submit touches every field, so all errors show. Add `novalidate`, or the browser checks `required` fields itself and never sends the submit (a `phem-form` controller adds it for you). A handler for another event, like a separate "Save" button, can touch every field with `Phem\Form\TouchedFields::touchAll($request)`.

`isValid()` always checks every field, so a tampered request can't save invalid data. Install `symfony/form`.

## Warn About Unsaved Changes

A bound field the user changed, whose value the server hasn't received yet, gets the `phem-dirty` class, and so do its component, its form and the root element:

```css
input.phem-dirty { border-color: orange; }
form.phem-dirty .unsaved-hint { display: inline; }
```

Add `data-phem-guard` to ask for confirmation before the user leaves the page with dirty fields inside the element. Put it on `<Root>` to cover the whole page:

```php
<form onSubmit={{ save }} data-phem-guard={{ 'Discard the draft?' }}>
    <input phem:bind={{ title }} />
    <button type="submit">Save</button>
</form>
```

Only bound fields and file inputs can be dirty. A page in a modal also asks before the modal closes (see [Open a page in a modal](pages.md#open-a-page-in-a-modal)).

### Ask Until the Changes Are Saved

A field is dirty only until its value reaches the server. With [`phem:live`](#send-each-change-to-the-server), or after any other event of the page, like a search in a combobox, the server already has every bound value. No field is dirty, so the guard doesn't ask, even though nothing is saved yet.

The server knows better. Tell the guard with `data-phem-guard-unsaved`, and it asks while the value is true, just like it does for a dirty field:

```php
public function render(): Node
{
    $unsaved = $this->draft != TaskDraft::of($this->task);

    return (
        <form onSubmit={{ save }} data-phem-guard={{ 'Discard the changes?' }} data-phem-guard-unsaved={{ unsaved }}>
            <input phem:bind={{ draft.title }} phem:live />
            <button type="submit">Save</button>
            {% if unsaved %}<p>Changes not saved</p>{% endif %}
        </form>
    );
}
```

Each render updates the flag. After a change reaches the server, the form renders `data-phem-guard-unsaved="true"`, and every way out of the page asks: a link, a script or form visit, closing a modal, and the browser's own `beforeunload` prompt. Once `save` runs, the form renders `data-phem-guard-unsaved="false"` and the user leaves with no question.

Pass a boolean: the guard treats any value but `"false"` as unsaved, so a count of `0` would still ask. The flag only counts on a `data-phem-guard` element, and a dirty field still makes the guard ask on its own. It's meant for a form that saves through a handler (`onSubmit={{ save }}`): a plain Turbo form that posts to another URL would ask before the visit of its own redirect. It doesn't add the `phem-dirty` class: that class still means "the server doesn't have this value yet", so style the unsaved state from your own render, like the hint above.

By default, `window.confirm()` asks the question. To ask in a `<dialog>` of your page instead, pass its selector in `data-phem-guard-dialog`, and the accept button's label in `data-phem-guard-accept`. It's the same dialog as [`phem-confirm`](controllers.md#ask-in-a-dialog-of-the-page), so one dialog in the layout can serve both:

```php
<form onSubmit={{ save }} data-phem-guard={{ 'Discard the draft?' }}
      data-phem-guard-dialog="#confirm" data-phem-guard-accept="Discard">
    <input phem:bind={{ title }} />
    <button type="submit">Save</button>
</form>

<dialog id="confirm" aria-describedby="confirm-message">
    <form method="dialog">
        <p id="confirm-message" data-phem-confirm-message></p>
        <button value="cancel">Back</button>
        <button value="confirm" data-phem-confirm-accept>Yes</button>
    </form>
</dialog>
```

When the user clicks a Turbo link with dirty fields, the browser holds the click, fills `[data-phem-confirm-message]` and `[data-phem-confirm-accept]`, and opens the dialog. If it closes with the value `confirm`, the browser follows the link. Any other close, like **Back** or Escape, keeps the user on the page.

The dialog only handles link clicks. A visit started by a script or a Turbo form submit, the modal of a page, or a dialog the selector can't find falls back to `window.confirm()`. A reload, a closed tab or a link that leaves the app shows the browser's own `beforeunload` prompt, whose text you can't change.

## Validation Reference

| Method | Result |
|---|---|
| `error($field)` | The handler's error, the first error of a touched field, the error of the last `#[MapForm]` form or `#[MapUploadedFile]` files, or `null` |
| `hasError($field)` | `true` when the field has an error |
| `errors()` | All the errors |
| `touched($field)` | `true` when the user touched the field |
| `valid()` | `true` when there's no error |
| `touch(...$fields)` | A new `Validation` with these fields touched |
| `withError($field, $message)` | A new `Validation` with a handler error on this field (see [Add an error from a handler](#add-an-error-from-a-handler)) |
| `without($path)` | A new `Validation` with no touched field and no error on this path or under it (see [Bind a property of a draft object](#bind-a-property-of-a-draft-object)) |
