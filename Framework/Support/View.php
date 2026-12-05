<?php

namespace Framework\Support;

/**
 * Helper available in every view and layout as the variable $view.
 *
 * The view uses it to choose the layout ($view->setLayout('auth')) and to set the title of the page
 * ($view->setTitle('Posts')). The view is rendered before the layout, so the layout can print the title set by the view
 * (<?= e($view->getTitle('My app')) ?>).
 */
class View
{
    /** @var mixed Reference to layout slot in the renderer */
    private $layoutSlot;

    /** @var string|null Title of the page set by the view. */
    private ?string $title = null;

    /**
     * @param mixed $layoutSlot Reference to a variable that stores selected layout name (or null)
     */
    public function __construct(& $layoutSlot)
    {
        // store reference so calls to layout() update the renderer state
        $this->layoutSlot =& $layoutSlot;
    }

    /**
     * Choose a layout for the current view.
     * Pass null to render without a layout.
     */
    public function setLayout(?string $name): void
    {
        $this->layoutSlot = $name;
    }

    /**
     * Sets the title of the page (typically printed by the layout in the <title> element).
     *
     * @param string $title The title (plain text, the layout escapes it).
     */
    public function setTitle(string $title): void
    {
        $this->title = $title;
    }

    /**
     * Returns the title of the page set by the view.
     *
     * @param string $default The title used if the view did not set any.
     * @return string The title (plain text, escape it by e() when printing).
     */
    public function getTitle(string $default = ''): string
    {
        return $this->title ?? $default;
    }
}
