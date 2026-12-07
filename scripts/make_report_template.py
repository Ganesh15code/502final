#!/usr/bin/env python3
"""Generate a blank ICT502 group assignment report template."""

from __future__ import annotations

from pathlib import Path

from docx import Document
from docx.enum.section import WD_SECTION
from docx.enum.table import WD_CELL_VERTICAL_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Cm, Inches, Pt, RGBColor


ROOT = Path(__file__).resolve().parents[1]
OUTPUT = ROOT / "ICT502_Group_X.docx"


def set_cell_shading(cell, fill: str) -> None:
    properties = cell._tc.get_or_add_tcPr()
    shading = OxmlElement("w:shd")
    shading.set(qn("w:fill"), fill)
    properties.append(shading)


def set_repeat_table_header(row) -> None:
    properties = row._tr.get_or_add_trPr()
    repeat = OxmlElement("w:tblHeader")
    repeat.set(qn("w:val"), "true")
    properties.append(repeat)


def add_field(paragraph, instruction: str, display_text: str) -> None:
    run = paragraph.add_run()
    begin = OxmlElement("w:fldChar")
    begin.set(qn("w:fldCharType"), "begin")
    begin.set(qn("w:dirty"), "true")
    instruction_text = OxmlElement("w:instrText")
    instruction_text.set(qn("xml:space"), "preserve")
    instruction_text.text = f" {instruction} "
    separate = OxmlElement("w:fldChar")
    separate.set(qn("w:fldCharType"), "separate")
    displayed = OxmlElement("w:t")
    displayed.text = display_text
    end = OxmlElement("w:fldChar")
    end.set(qn("w:fldCharType"), "end")
    run._r.extend((begin, instruction_text, separate, displayed, end))


def configure_styles(document: Document) -> None:
    normal = document.styles["Normal"]
    normal.font.name = "Calibri"
    normal.font.size = Pt(11)
    normal.font.color.rgb = RGBColor(35, 45, 55)
    normal.paragraph_format.line_spacing = 1.15
    normal.paragraph_format.space_after = Pt(6)

    for style_name, size, color in (
        ("Heading 1", 16, "17365D"),
        ("Heading 2", 12, "24527A"),
    ):
        style = document.styles[style_name]
        style.font.name = "Calibri"
        style.font.size = Pt(size)
        style.font.bold = True
        style.font.color.rgb = RGBColor.from_string(color)
        style.paragraph_format.keep_with_next = True
        style.paragraph_format.space_before = Pt(14 if style_name == "Heading 1" else 9)
        style.paragraph_format.space_after = Pt(5)

    caption = document.styles["Caption"]
    caption.font.name = "Calibri"
    caption.font.size = Pt(10)
    caption.font.italic = True
    caption.font.color.rgb = RGBColor(80, 80, 80)
    caption.paragraph_format.space_before = Pt(6)
    caption.paragraph_format.space_after = Pt(6)

    if "Reference Entry" not in document.styles:
        reference = document.styles.add_style("Reference Entry", 1)
    else:
        reference = document.styles["Reference Entry"]
    reference.base_style = normal
    reference.font.name = "Calibri"
    reference.font.size = Pt(11)
    reference.paragraph_format.left_indent = Inches(0.5)
    reference.paragraph_format.first_line_indent = Inches(-0.5)
    reference.paragraph_format.line_spacing = 1.15
    reference.paragraph_format.space_after = Pt(6)


def add_prompt(document: Document, text: str) -> None:
    paragraph = document.add_paragraph()
    paragraph.paragraph_format.left_indent = Inches(0.15)
    run = paragraph.add_run(f"[{text}]")
    run.italic = True
    run.font.color.rgb = RGBColor(95, 105, 115)


def add_placeholder_table(document: Document, headers: list[str], rows: int = 2):
    table = document.add_table(rows=rows + 1, cols=len(headers))
    table.style = "Table Grid"
    table.autofit = True
    for index, header in enumerate(headers):
        cell = table.rows[0].cells[index]
        cell.text = header
        set_cell_shading(cell, "DCE6F1")
        for run in cell.paragraphs[0].runs:
            run.bold = True
            run.font.name = "Calibri"
            run.font.size = Pt(10)
    set_repeat_table_header(table.rows[0])

    for row in table.rows[1:]:
        for cell in row.cells:
            cell.text = ""
            cell.vertical_alignment = WD_CELL_VERTICAL_ALIGNMENT.CENTER
    document.add_paragraph()
    return table


def add_contents_field(document: Document) -> None:
    paragraph = document.add_paragraph()
    run = paragraph.add_run()
    begin = OxmlElement("w:fldChar")
    begin.set(qn("w:fldCharType"), "begin")
    begin.set(qn("w:dirty"), "true")
    instruction = OxmlElement("w:instrText")
    instruction.set(qn("xml:space"), "preserve")
    instruction.text = ' TOC \\o "1-2" \\h \\z \\u '
    separate = OxmlElement("w:fldChar")
    separate.set(qn("w:fldCharType"), "separate")
    run._r.extend((begin, instruction, separate))
    placeholder = paragraph.add_run(
        "Open in Word and update the table if it has not populated automatically."
    )
    placeholder.italic = True
    placeholder.font.color.rgb = RGBColor(95, 105, 115)
    end_run = paragraph.add_run()
    end = OxmlElement("w:fldChar")
    end.set(qn("w:fldCharType"), "end")
    end_run._r.append(end)


def configure_document(document: Document) -> None:
    section = document.sections[0]
    section.page_width = Cm(21)
    section.page_height = Cm(29.7)
    section.top_margin = Cm(2.5)
    section.bottom_margin = Cm(2.5)
    section.left_margin = Cm(2.5)
    section.right_margin = Cm(2.5)
    section.start_type = WD_SECTION.NEW_PAGE
    configure_styles(document)

    footer = section.footer.paragraphs[0]
    footer.alignment = WD_ALIGN_PARAGRAPH.CENTER
    footer.add_run("Page ")
    add_field(footer, "PAGE", "1")
    footer.add_run(" of ")
    add_field(footer, "NUMPAGES", "1")

    settings = document.settings.element
    update_fields = settings.find(qn("w:updateFields"))
    if update_fields is None:
        update_fields = OxmlElement("w:updateFields")
        settings.append(update_fields)
    update_fields.set(qn("w:val"), "true")


def build_document() -> Document:
    document = Document()
    configure_document(document)

    title = document.add_paragraph()
    title.alignment = WD_ALIGN_PARAGRAPH.CENTER
    title.paragraph_format.space_before = Pt(50)
    run = title.add_run("ICT502 Internet and Web Development")
    run.bold = True
    run.font.name = "Calibri"
    run.font.size = Pt(18)
    run.font.color.rgb = RGBColor(23, 54, 93)

    subtitle = document.add_paragraph()
    subtitle.alignment = WD_ALIGN_PARAGRAPH.CENTER
    run = subtitle.add_run("Assessment 3 Group Assignment")
    run.bold = True
    run.font.size = Pt(15)

    document.add_paragraph()
    for label, placeholder in (
        ("Project title", "[Project title]"),
        ("Group number", "[Group number]"),
        ("Group members and student IDs", "[Member name — student ID; add each member]"),
        ("Submission date", "[Submission date]"),
        ("Website URL", "[Website URL]"),
        ("School", "[School name]"),
    ):
        paragraph = document.add_paragraph()
        paragraph.alignment = WD_ALIGN_PARAGRAPH.CENTER
        paragraph.add_run(f"{label}: ").bold = True
        paragraph.add_run(placeholder)

    note = document.add_paragraph()
    note.alignment = WD_ALIGN_PARAGRAPH.CENTER
    note.paragraph_format.space_before = Pt(28)
    run = note.add_run("Title page is excluded from the report word count.")
    run.italic = True
    run.font.size = Pt(9)
    document.add_page_break()

    document.add_heading("Table of Contents", level=1)
    add_contents_field(document)
    document.add_page_break()

    sections = [
        (
            "1. Introduction and Scenario Understanding [~200 words]",
            [
                "What problem or need does the scenario describe?",
                "Who are the intended users, and what are the project goals?",
            ],
        ),
        (
            "2. Application Features [~250 words]",
            [
                "Which customer features support the main user journeys?",
                "Which admin features support management and oversight?",
            ],
        ),
        (
            "3. Technologies Used and Justification [~250 words]",
            [
                "Which languages, frameworks, libraries, and services were used?",
                "Why were these technologies suitable for the project requirements?",
            ],
        ),
        (
            "4. Design and Development Process [~350 words]",
            [
                "How did the team plan, design, and develop the application?",
                "How is the database structured, and how do its tables relate?",
            ],
        ),
        (
            "5. Security, Privacy, Accessibility and Usability [~300 words]",
            [
                "What measures protect user data and application access?",
                "How were accessibility and ease of use considered and checked?",
            ],
        ),
        (
            "6. Testing Process and Results [~250 words]",
            [
                "Which tests were run, and what failed or needed fixing?",
                "How were issues resolved, and where is the supporting evidence?",
            ],
        ),
        (
            "7. Challenges and Solutions [~150 words]",
            [
                "What were the main technical or teamwork challenges?",
                "How did the team address them, and what was learned?",
            ],
        ),
        (
            "8. Recommendations and Team Contribution [~150 words]",
            [
                "What improvements should be prioritised next, and why?",
                "What did each member contribute, and what evidence supports it?",
            ],
        ),
    ]

    for heading, prompts in sections:
        document.add_heading(heading, level=1)
        for prompt in prompts:
            add_prompt(document, prompt)

        if heading.startswith("2."):
            document.add_heading("Customer features", level=2)
            add_prompt(document, "Which customer tasks can users complete?")
            document.add_heading("Admin features", level=2)
            add_prompt(document, "Which administrative tasks can authorised staff complete?")
        elif heading.startswith("4."):
            document.add_heading("Database tables", level=2)
            document.add_paragraph("Table 1. Database table summary", style="Caption")
            add_placeholder_table(
                document,
                ["Table name", "Purpose", "Key fields", "Relationships"],
                rows=3,
            )
        elif heading.startswith("6."):
            document.add_heading("Test results", level=2)
            document.add_paragraph("Table 2. Test results", style="Caption")
            add_placeholder_table(
                document,
                ["ID", "Area", "Steps", "Expected result", "Actual result", "Pass/fail"],
                rows=3,
            )
        elif heading.startswith("8."):
            document.add_heading("Team contribution", level=2)
            document.add_paragraph("Table 3. Team contribution", style="Caption")
            add_placeholder_table(
                document,
                ["Member", "Tasks", "Evidence"],
                rows=3,
            )

    document.add_heading("9. Website URL", level=1)
    add_prompt(document, "Paste the deployed website URL here: ______________________________")
    add_prompt(document, "Does the link open for the intended audience?")

    document.add_heading("10. Acknowledgement of Generative AI Use", level=1)
    add_prompt(
        document,
        "state which AI tools were used, for what, and that the final work is the group's own",
    )
    add_prompt(document, "How did the group review and verify any AI-assisted material?")

    document.add_heading("11. References", level=1)
    add_prompt(document, "Format all sources and in-text citations according to APA 7th edition.")
    add_prompt(document, "Does every in-text citation have a matching reference entry?")
    reference = document.add_paragraph(style="Reference Entry")
    reference.add_run("[Author, A. A. (Year). Title of work. Publisher or website. URL]")

    return document


def main() -> None:
    document = build_document()
    document.save(OUTPUT)
    print(f"Created {OUTPUT}")


if __name__ == "__main__":
    main()
