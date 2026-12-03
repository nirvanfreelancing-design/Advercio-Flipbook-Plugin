import os, sys
OUT = (sys.argv[1] if len(sys.argv) > 1 else os.path.dirname(os.path.abspath(__file__))) + "/"
from reportlab.lib.pagesizes import A4, landscape
from reportlab.pdfgen import canvas
from reportlab.lib.colors import HexColor
import random
def book(path, size, n, title, links=True, outline=True):
    c = canvas.Canvas(path, pagesize=size)
    c.setTitle(title); c.setAuthor("Advercio QA")
    W,H = size
    cols=["#7047EB","#111426","#A78BFA","#2EC4B6","#FF6B6B","#FFB703"]
    for i in range(1,n+1):
        c.bookmarkPage("p%d"%i)
        if outline and (i==1 or i%5==0): c.addOutlineEntry("Chapter %d"%i, "p%d"%i, level=0)
        c.setFillColor(HexColor(cols[i%len(cols)])); c.rect(0,H-120,W,120,fill=1,stroke=0)
        c.setFillColor(HexColor("#FFFFFF")); c.setFont("Helvetica-Bold",36); c.drawString(40,H-80,"%s — Page %d"%(title,i))
        c.setFillColor(HexColor("#111426")); c.setFont("Helvetica",14)
        y=H-170
        for k in range(18):
            c.drawString(40,y,"Line %d on page %d. Searchable keyword %s here."%(k+1,i,"ZEBRA%d"%i if k==3 else "lorem"))
            y-=22
            if y<120: break
        c.setFont("Helvetica-Bold",120); c.setFillColor(HexColor("#EEEDF7")); c.drawCentredString(W/2,90,str(i))
        if links and i==1 and n>=10:
            c.setFillColor(HexColor("#7047EB")); c.setFont("Helvetica",16)
            c.drawString(40,150,"Go to page 10 (internal)"); c.linkAbsolute("", "p10", (36,140,260,170))
            c.drawString(320,150,"example.com (external)"); c.linkURL("https://example.com/", (316,140,520,170))
        c.showPage()
    c.save()
book(OUT+"portrait-a4.pdf", A4, 24, "Portrait")
book(OUT+"landscape.pdf", landscape(A4), 12, "Landscape")
book(OUT+"square.pdf", (600,600), 8, "Square")
book(OUT+"large-300.pdf", A4, 300, "Large", outline=True)
# mixed sizes
c=canvas.Canvas(OUT+"mixed.pdf", pagesize=A4)
for i,s in enumerate([A4, landscape(A4), (400,400), A4]):
    c.setPageSize(s); c.drawString(50,50,"Mixed %d"%i); c.showPage()
c.save()
# Malicious / invalid samples used by the security tests.
open(OUT+"js.pdf","wb").write(b"%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R/OpenAction 4 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\n4 0 obj<</S/JavaScript/JS(app.alert('x'))>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n")
open(OUT+"polyglot.pdf","wb").write(b"<html><script>alert(1)</script></html>\n%PDF-1.4\n%%EOF\n"+b" "*100)
open(OUT+"php.pdf","wb").write(b"<?php system($_GET['c']); ?>"+b" "*100)
data=open(OUT+"portrait-a4.pdf","rb").read()
open(OUT+"truncated.pdf","wb").write(data[:len(data)//2])
if "--big" in sys.argv:
    import random, io
    from PIL import Image
    c = canvas.Canvas(OUT+"big.pdf", pagesize=A4)
    for i in range(120):
        im = Image.frombytes("RGB", (900, 1270), os.urandom(900*1270*3))
        buf = io.BytesIO(); im.save(buf, "JPEG", quality=90); buf.seek(0)
        from reportlab.lib.utils import ImageReader
        c.drawImage(ImageReader(buf), 0, 0, *A4); c.setFont("Helvetica-Bold", 40); c.drawString(40, 40, "Big %d" % (i+1)); c.showPage()
    c.save()
