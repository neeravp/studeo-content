<?php

declare(strict_types=1);

namespace Studeo\Content\Enums;

enum ContentAbility: string
{
    case DocumentViewDraft = 'content.document.view_draft';
    case DocumentCreate = 'content.document.create';
    case DocumentPublish = 'content.document.publish';
    case DocumentDiscardDraft = 'content.document.discard_draft';
    case DocumentDelete = 'content.document.delete';
    case DocumentSyncBlueprint = 'content.document.sync_blueprint';
    case SectionCreate = 'content.section.create';
    case SectionUpdate = 'content.section.update';
    case SectionReorder = 'content.section.reorder';
    case SectionDelete = 'content.section.delete';
    case ArticleCreate = 'content.article.create';
    case ArticleUpdate = 'content.article.update';
    case ArticleReorder = 'content.article.reorder';
    case ArticleDelete = 'content.article.delete';
    case BlockCreate = 'content.block.create';
    case BlockUpdate = 'content.block.update';
    case BlockReorder = 'content.block.reorder';
    case BlockDelete = 'content.block.delete';
    case MediaUpload = 'content.media.upload';
}
