---
layout: default
generator: pagination
pagination:
    max_per_page: 6
use:
    - posts
---

<h1>Welcome to {{site.title}}</h1>

<h2>Recent Posts</h2>
{% for post in page.pagination.items %}
    <article>
        <header>
            <div><h2><a href="{{ site.url }}{{ post.url }}">{{ post.title }}</a></h2></div>
            <div>{{post.date|date("F j, Y")}}</div>
        </header>
        <div>
                {# Split the post into an array using explode().
                   Because we provide a length of 2, the "rest"
                   of the post will be stored in the second array
                   element, even if there are multiple breakpoints. #}
                {% set break_array =
                    post.blocks.content|split('<!-- break -->', 2) %}

                {# Output the first element of the array in raw mode #}
                {{ break_array[0]|raw }}

                {# Detect if there is more to the post. If the post
                   was only one array element with no breakpoints,
                   it would all have shown up. This Read More link should
                   only show up if there is overflow to the post. #}
                {% if break_array|length > 1 %}
                    <div><a href="{{ site.url }}{{ post.url }}">
                        Read more of this post »
                    </a></div>
                {% endif %}
        </div>
        {% if post.meta.tags %}
        <div>
            <small>Tags: {% for tag in post.meta.tags %}
            <a href="{{ site.url }}/posts/tags/{{ tag }}">{{ tag }}</a>
            {% endfor %}
            </small>
        </div>
        {% endif %}
    </article>
{% else %}
<p>There no recent posts.</p>
{% endfor %}

{% import 'macros.twig' as util %}
{{ util.pagination(page, site.url, '« Newer Posts', 'Older Posts »') }}
